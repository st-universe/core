import assert from "node:assert/strict";
import fs from "node:fs";
import { test } from "node:test";
import { JSDOM } from "jsdom";

const source = fs.readFileSync(new URL("../../src/Public/static/js/popup.js", import.meta.url), "utf8");

function fixture(t) {
	const { window } = new JSDOM('<div id="popupWindow"><div id="popup-drag"></div></div>', { runScripts: "outside-only" });
	t.after(() => window.close());
	const { document } = window;
	window.$ = id => document.getElementById(id);
	window.eval(source);
	const popup = window.$("popupWindow");
	popup.getBoundingClientRect = () => ({ left: 80, top: 60 });
	document.body.style.userSelect = "text";
	const mouse = (target, type, button = 0) => {
		target.dispatchEvent(new window.MouseEvent(type, { bubbles: true, clientX: 100, clientY: 120, button }));
	};
	return { window, document, popup, mouse };
}

test("Opening a popup repeatedly does not register idle document drag listeners", t => {
	const { window, document, popup, mouse } = fixture(t);
	const added = [];
	const listen = document.addEventListener.bind(document);
	document.addEventListener = (name, ...args) => {
		if (name === "mousemove" || name === "mouseup") added.push(name);
		listen(name, ...args);
	};
	for (let i = 0; i < 10; i++) {
		popup.innerHTML = '<div id="popup-drag"></div>';
		window.updatePopup(null, 300, 80, 60);
		window.enablePopupDrag();
	}
	assert.deepEqual(added, []);
	mouse(window.$("popup-drag"), "mousedown");
	assert.deepEqual(added, ["mousemove", "mouseup"]);
	document.dispatchEvent(new window.MouseEvent("mousemove", { clientX: 137, clientY: 170 }));
	assert.equal(popup.style.left, "117px");
	assert.equal(popup.style.top, "110px");
	mouse(document, "mouseup");
	mouse(document, "mousemove");
	assert.equal(popup.style.left, "117px");
	assert.equal(document.body.style.userSelect, "text");
});

test("An interrupted drag restores text selection and leaves the next popup in place", t => {
	const { window, document, popup, mouse } = fixture(t);
	for (const stop of [() => window.closeAjaxWindow(), () => window.dispatchEvent(new window.Event("blur")), () => window.enablePopupDrag()]) {
		window.updatePopup(null, 300, 40, 30);
		const handle = window.$("popup-drag");
		mouse(handle, "mousedown", 2);
		assert.equal(document.body.style.userSelect, "text");
		mouse(handle, "mousedown");
		assert.equal(document.body.style.userSelect, "none");
		stop();
		assert.equal(document.body.style.userSelect, "text");
		mouse(document, "mousemove");
		assert.equal(popup.style.left, "40px");
		assert.equal(popup.style.top, "30px");
	}
});
