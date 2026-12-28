import assert from "node:assert/strict";
import fs from "node:fs";
import vm from "node:vm";
import { test } from "node:test";
import { JSDOM } from "jsdom";

const source = fs.readFileSync(new URL("../../src/Public/static/js/userStarmap.js", import.meta.url), "utf8");
const layer = { id: 2, width: 120, height: 120 };
const data = { layer, imageVersion: "abc 123", fullyExplored: false };

function setup(element) {
	const requests = [];
	const clips = [];
	const window = {
		document: { readyState: "loading", addEventListener() {} },
		requestAnimationFrame() {}, cancelAnimationFrame() {}, performance,
		setInterval: () => 1, clearInterval() {}, devicePixelRatio: 2,
		XMLHttpRequest: class {
			open(method, url) { this.url = url; }
			send() { requests.push(this); }
		},
		Path2D: class {
			rects = [];
			lines = [];
			rect(...rect) { this.rects.push(rect); }
			moveTo(...point) { this.start = point; }
			lineTo(...point) { this.lines.push([...this.start, ...point]); }
		}
	};
	window.window = window;
	vm.runInNewContext(source.replace("window.initUserStarmap = initUserStarmap;",
		"window.map = { loadBackground, draw, getFieldAtScreen, zoomAtScreenPoint };"), window);
	const state = {
		root: { isConnected: true, querySelector: () => element },
		imageUrl: "starmap.php?SHOW_USER_STARMAP_IMAGE=1", loadId: 1,
		status: {}, loading: { style: {} }, loadingDots: 1, loadingTimer: 0, loadingProgress: 35,
		canvasWidth: 842, canvasHeight: 624, mapPixelWidth: 3600, mapPixelHeight: 3600,
		layerWidth: 120, layerHeight: 120, cellSize: 30, scale: 1.5,
		viewInitialized: true, viewX: 1807.5, viewY: 292.5, tooltip: { style: {} },
		visibleRuns: [{ y: 13, startX: 65, endX: 66 }], iconFields: [], contactAnimations: new Map(),
		fieldByKey: new Map([["66:13", { x: 66, y: 13 }]]),
		ctx: new Proxy({ clip: mask => { if (mask) clips.push(mask.rects); } }, {
			get: (target, key) => target[key] ?? (() => {})
		})
	};
	return { state, map: window.map, requests, clips };
}

test("the background follows the same fractional viewport, exploration and zoom anchor as field selection", async () => {
	const element = {
		loadMap: current => assert.equal(current, layer),
		updateView(view) { this.view = view; }
	};
	const { map, state, clips, requests } = setup(element);
	await map.loadBackground(state, data, 1);
	assert.equal(element.hidden, true);
	map.draw(state);
	assert.equal(element.hidden, false);
	assert.deepEqual(clips, [[[1920, 360, 60, 30]]]);
	assert.deepEqual({ ...element.view }, { left: 42, top: 24, width: 800, height: 600, x: 60.25, y: 9.75, cellSize: 45 });
	const center = () => {
		const v = element.view;
		return [v.left + (65.5 - v.x) * v.cellSize, v.top + (12.5 - v.y) * v.cellSize];
	};
	const before = center();
	assert.equal(map.getFieldAtScreen(state, ...before), state.fieldByKey.get("66:13"));
	map.zoomAtScreenPoint(state, ...before, 2);
	map.draw(state);
	assert.deepEqual(center(), before);
	assert.equal(element.view.cellSize, 90);
	assert.equal(map.getFieldAtScreen(state, ...before), state.fieldByKey.get("66:13"));
	assert.equal(requests.length, 0);
});

test("panning past partial cells keeps each coordinate within its own axis", async () => {
	const { map, state } = setup({ loadMap() {}, updateView() {} });
	const labels = [];
	state.ctx.measureText = () => ({ width: 14 });
	state.ctx.fillText = (text, x, y) => labels.push({ text, x, y });
	Object.assign(state, { colors: {}, dataLoaded: true, scale: 2.4, viewX: 62.67 * 30, viewY: 16.67 * 30 });
	await map.loadBackground(state, { ...data, fullyExplored: true }, 1);
	map.draw(state);
	assert.ok(labels.some(label => label.text === "64"));
	assert.ok(labels.some(label => label.text === "18"));
	for (const { x, y } of labels) {
		if (y === 12) {
			assert.ok(x >= 42 + 7 && x <= state.canvasWidth - 7);
		} else {
			assert.equal(x, 36);
			assert.ok(y >= 24 + 6 && y <= state.canvasHeight - 6);
		}
	}
});

test("the overview keeps borders between owners and blends back to individual territory fields at close range", async () => {
	const { map, state } = setup({ loadMap() {}, updateView() {} });
	const fields = ["A", "A", "B"].map((territoryOwnerText, i) => ({
		x: i + 1, y: 1, hasTerritory: true, territoryColor: "red", territoryOwnerText
	}));
	let boxes = 0;
	state.ctx.strokeRect = () => boxes++;
	state.showTerritory = true;
	state.territoryFields = fields;
	state.fieldByKey = new Map(fields.map(field => [field.x + ":1", field]));
	state.scale = 0.2;
	await map.loadBackground(state, { ...data, fullyExplored: true }, 1);
	map.draw(state);
	const { area, border } = state.background.outlines.get("red");
	assert.equal(area.rects.length, 3);
	assert.ok(!border.lines.some(([x1, , x2]) => x1 === 30 && x2 === 30));
	assert.ok(border.lines.some(([x1, , x2]) => x1 === 60 && x2 === 60));
	assert.equal(boxes, 0);
	state.scale = 1;
	map.draw(state);
	assert.equal(boxes, 3);
	state.background = null;
	state.scale = 0.2;
	map.draw(state);
	assert.equal(boxes, 6);
});

test("the full layer clips the background to its edges and a later failure falls back just once", async () => {
	let fail;
	const element = {
		loadMap(layer, fallback) { fail = fallback; },
		updateView() {},
		dispose() { this.closed = true; }
	};
	const { map, state, clips, requests } = setup(element);
	await map.loadBackground(state, { ...data, fullyExplored: true }, 1);
	map.draw(state);
	assert.deepEqual(clips, [[[0, 0, 3600, 3600]]]);
	element.updateView = () => { throw Error("context lost"); };
	map.draw(state);
	fail();
	assert.equal(element.hidden, true);
	assert.equal(element.closed, true);
	assert.equal(state.background, null);
	assert.equal(requests.length, 1);
	assert.match(requests[0].url, /SHOW_USER_STARMAP_IMAGE=1&v=abc%20123&download=/);
});

test("a missing or unavailable renderer loads the original map image", async () => {
	for (const element of [null, {}, { async loadMap() { throw Error(); } }]) {
		const { map, state, requests } = setup(element);
		await map.loadBackground(state, data, 1);
		assert.equal(state.background, null);
		assert.equal(requests.length, 1);
	}
});

test("late background responses and failures cannot replace a newer map or restart a detached map", async () => {
	let resolve, fail;
	const element = {
		loadMap(layer, fallback) {
			fail = fallback;
			return new Promise(done => { resolve = done; });
		}
	};
	const { map, state, requests } = setup(element);
	const pending = map.loadBackground(state, data, 1);
	const staleFailure = fail;
	element.loadMap = (layer, fallback) => { fail = fallback; };
	await map.loadBackground(state, data, ++state.loadId);
	const current = state.background;
	resolve();
	await pending;
	staleFailure();
	assert.equal(state.background, current);
	state.root.isConnected = false;
	fail();
	assert.equal(requests.length, 0);
});

test("replacing inner content releases the active map, its live connection and global listeners", async t => {
	const template = fs.readFileSync(new URL("../../src/html/view/map.twig", import.meta.url), "utf8");
	const { window } = new JSDOM('<div id="innerContent">' + template + "</div>", {
		url: "https://local.test/starmap.php", runScripts: "outside-only"
	});
	t.after(() => window.close());
	let signal, socket, resized = 0;
	window.requestAnimationFrame = () => 1;
	window.HTMLCanvasElement.prototype.getContext = () => ({ setTransform() { resized++; } });
	window.fetch = async (url, options) => {
		if (url.includes("SHOW_USER_STARMAP_REALTIME")) {
			return { ok: true, json: async () => ({ token: "test", webSocketUrl: "/live" }) };
		}
		signal = options.signal;
		return new Promise(() => {});
	};
	window.WebSocket = class extends window.EventTarget {
		constructor() { super(); socket = this; }
		close() { this.closed = true; this.dispatchEvent(new window.Event("close")); }
	};
	window.eval(source);
	await new Promise(setImmediate);
	window.document.getElementById("userStarmapShowSensorContacts").click();
	await new Promise(setImmediate);
	assert.ok(socket);
	assert.equal(signal.aborted, false);
	window.document.getElementById("innerContent").replaceChildren();
	await new Promise(setImmediate);
	assert.equal(signal.aborted, true);
	assert.equal(socket.closed, true);
	window.dispatchEvent(new window.Event("resize"));
	assert.equal(resized, 1);
});
