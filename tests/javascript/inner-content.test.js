import assert from "node:assert/strict";
import fs from "node:fs";
import vm from "node:vm";
import { test } from "node:test";

const source = fs.readFileSync(new URL("../../src/Public/static/js/default.js", import.meta.url), "utf8");

function page() {
	const requests = [], updates = [], history = [];
	const context = vm.createContext({
		window: {
			history: {
				pushState: (data, title, url) => history.push(["push", url]),
				replaceState: (data, title, url) => history.push(["replace", url])
			},
			location: {}, scrollTo() {}
		},
		document: { addEventListener() {} },
		isTutorial: false, closeAjaxWindow() {},
		$: id => ({ update: html => updates.push([id, html]) }),
		Ajax: {
			Request: function (url, options) {
				this.transport = {};
				requests.push({ url, options, transport: this.transport });
			}
		}
	});
	vm.runInContext(source, context);
	return { context, requests, updates, history };
}

test("Die klassische Navigation verwendet GET, behält die Historie und blockiert parallele Seitenwechsel", () => {
	const { context, requests, updates, history } = page();
	context.switchInnerContent("SHOW_SPACECRAFT", "", "id=41", "/ship.php");
	context.switchInnerContent("SHOW_SPACECRAFT", "", "id=42", "/ship.php");
	assert.equal(requests.length, 1);
	assert.equal(requests[0].url, "/ship.php?SHOW_SPACECRAFT=1&id=41&switch=1");
	assert.equal(requests[0].options.method, "get");
	assert.equal(requests[0].transport.timeout, undefined);
	requests[0].options.onComplete({ status: 200, responseText: "Seite" });
	assert.deepEqual(updates, [["innerContent", "Seite"]]);
	assert.deepEqual(history, [["push", "/ship.php?SHOW_SPACECRAFT=1&id=41"]]);
	assert.equal(context.isUpdateInProgress, false);
});

test("POST mit einer neutralen Zieladresse legt keine Befehlsdaten im Browserverlauf ab", () => {
	const { context, requests, updates, history } = page();
	const post = { ebattload: "3", sstr: "aktuell" };
	const url = "/ship.php?SHOW_SPACECRAFT=1&id=42";
	context.switchInnerContent("B_USE_BATTERY", "", "id=42", undefined, url, {
		post, replaceHistory: true, timeout: 15000
	});
	const request = requests[0];
	assert.equal(request.url, "?B_USE_BATTERY=1&id=42&switch=1");
	assert.equal(request.options.method, "post");
	assert.equal(request.options.updateInnerContent, true);
	assert.equal(request.transport.timeout, 15000);
	assert.deepEqual(request.options.parameters, post);
	request.options.onComplete({ status: 200, responseText: "Aktualisiert" });
	assert.deepEqual(updates, [["innerContent", "Aktualisiert"]]);
	assert.deepEqual(history, [["replace", url]]);
});

test("Bei Verbindungsfehlern bleiben Seite und Verlauf erhalten, die normale Abmeldung bleibt möglich", () => {
	const { context, requests, updates, history } = page();
	let failures = 0;
	const statuses = [0, 200, 204, 408, 429, 500, 503];
	for (const status of [...statuses, 400]) {
		context.switchInnerContent("SHOW_SPACECRAFT", "", "id=42", undefined, undefined, {
			onUnavailable: () => failures++
		});
		requests.at(-1).options.onComplete({ status, responseText: status === 200 ? " " : "Fehler" });
		assert.equal(context.isUpdateInProgress, false);
	}
	assert.equal(failures, statuses.length);
	assert.equal(requests.length, statuses.length + 1);
	assert.deepEqual(updates, [["innerContent", "Fehler"]]);
	assert.equal(history.length, 0);
	assert.equal(context.window.location.href, "/index.php");
});
