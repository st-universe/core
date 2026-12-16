import assert from 'node:assert/strict';
import fs from 'node:fs';
import { test } from 'node:test';
import { JSDOM } from 'jsdom';

const mainScript = fs.readFileSync(new URL('../../src/Public/static/js/default.js', import.meta.url), 'utf8');
const prototype = fs.readFileSync(new URL('../../src/Public/static/js/prototype.js', import.meta.url), 'utf8');

function setUpPage(t) {
    const dom = new JSDOM(
        '<title>Schiff 42</title><div id="innerContent"><section id="shipView">Schiff 42</section></div>',
        { url: 'https://stu.example/ship.php?SHOW_SPACECRAFT=1&id=42', runScripts: 'outside-only' }
    );
    const { window } = dom;
    t.after(() => window.close());
    window.eval(prototype);
    window.eval(mainScript);

    const requests = [];
    window.Ajax.Request = function (url, options) {
        requests.push({ url, options });
    };
    window.isTutorial = false;
    window.closeAjaxWindow = () => {};
    window.scrollTo = () => {};

    function respond(request, markup, status = 200) {
        request.options.onComplete({
            status,
            responseText: new window.String(markup)
        });
    }

    return { window, document: window.document, requests, respond };
}

test('a saved combat display failure keeps the current page silently until the next click', (t) => {
    const { window, document, requests, respond } = setUpPage(t);
    const shipView = document.getElementById('shipView');
    const originalUrl = window.location.href;
    const historyLength = window.history.length;
    const originalContent = document.getElementById('innerContent').innerHTML;

    window.actionToInnerContent('B_ATTACK_SPACECRAFT', 'id=42&target=43&sstr=once', 'Kampf', '/ship.php');
    assert.equal(requests.length, 1);
    assert.equal(requests[0].url, '/ship.php?B_ATTACK_SPACECRAFT=1&id=42&target=43&sstr=once&switch=1');
    respond(requests[0], '', 204);

    assert.equal(document.getElementById('shipView'), shipView);
    assert.equal(document.getElementById('innerContent').innerHTML, originalContent);
    assert.equal(window.history.length, historyLength);
    assert.equal(window.location.href, originalUrl);
    assert.equal(document.title, 'Schiff 42');
    assert.equal(requests.length, 1);
    assert.equal(window.isUpdateInProgress, false);

    window.actionToInnerContent('B_ATTACK_SPACECRAFT', 'id=42&target=43&sstr=once', undefined, '/ship.php');
    assert.equal(requests.length, 2);
    respond(requests[1], '<section id="shipView">Schiff 42 aktualisiert</section>');
    assert.equal(document.getElementById('shipView').textContent, 'Schiff 42 aktualisiert');
    assert.equal(window.isUpdateInProgress, false);
});

test('a normal switch still updates the view, title and browser history', (t) => {
    const { window, document, requests, respond } = setUpPage(t);
    const historyLength = window.history.length;

    window.switchInnerContent('SHOW_SPACECRAFT', 'Schiff <b>43</b>', 'id=43', '/ship.php');
    respond(requests[0], '<section id="newView">Schiff 43</section>');

    assert.equal(document.getElementById('shipView'), null);
    assert.equal(document.getElementById('newView').textContent, 'Schiff 43');
    assert.equal(document.title, 'Schiff 43');
    assert.equal(window.location.search, '?SHOW_SPACECRAFT=1&id=43');
    assert.equal(window.history.length, historyLength + 1);
    assert.equal(requests.length, 1);
    assert.equal(window.isUpdateInProgress, false);
});
