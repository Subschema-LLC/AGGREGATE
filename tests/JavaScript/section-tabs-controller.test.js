'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../assets/controllers/components/layout/section_tabs_controller.js'), 'utf8');
const SectionTabs = vm.runInNewContext(
    source.replace(/^import .*;\n/m, '').replace('export default class', 'class SectionTabs') + '\nSectionTabs;',
    {Controller: class {}}
);

function tabs({scrollWidth = 1200, clientWidth = 800, current = null} = {}) {
    const listeners = {};
    const attributes = {};
    const bar = {
        scrollWidth, clientWidth, scrollLeft: 0, scrolledBy: null,
        addEventListener: (name, handler) => { listeners[name] = handler; },
        removeEventListener: name => { delete listeners[name]; },
        setAttribute: (key, value) => { attributes[key] = value; },
        removeAttribute: key => { delete attributes[key]; },
        querySelector: () => current === null ? null : {closest: () => current},
        scrollBy({left}) { this.scrolledBy = left; },
    };
    const classes = new Set();
    const element = {ownerDocument: {defaultView: {}}, classList: {add: c => classes.add(c), remove: c => classes.delete(c)}};
    const previous = {hidden: true};
    const next = {hidden: true};
    const instance = Object.assign(new SectionTabs(), {element, barTarget: bar, previousTarget: previous, nextTarget: next});
    instance.connect();
    return {instance, bar, attributes, listeners, classes, previous, next};
}

test('a bar that fits shows no arrows and no fade', () => {
    const app = tabs({scrollWidth: 800});
    assert.equal(app.previous.hidden, true);
    assert.equal(app.next.hidden, true);
    assert.equal(app.attributes['data-clipped'], undefined);
    assert.ok(app.classes.has('is-scroll-managed'), 'the scrollbar is hidden only once the controller runs');
});

test('a clipped bar fades and offers an arrow on each clipped edge', () => {
    const app = tabs();
    assert.equal(app.attributes['data-clipped'], 'end');
    assert.equal(app.next.hidden, false);
    assert.equal(app.previous.hidden, true);
    app.bar.scrollLeft = 200;
    app.listeners.scroll();
    assert.equal(app.attributes['data-clipped'], 'start end');
    app.bar.scrollLeft = 400;
    app.listeners.scroll();
    assert.equal(app.attributes['data-clipped'], 'start');
    assert.equal(app.next.hidden, true);
    app.instance.previous();
    assert.ok(app.bar.scrolledBy < 0);
});

test('an up-and-down wheel scrolls the bar sideways until it reaches an end', () => {
    const app = tabs();
    let prevented = 0;
    const wheel = deltaY => app.listeners.wheel({deltaX: 0, deltaY, preventDefault: () => { prevented++; }});
    wheel(120);
    assert.equal(app.bar.scrollLeft, 120);
    assert.equal(prevented, 1);
    app.bar.scrollLeft = 0;
    const real = app.bar;
    Object.defineProperty(real, 'scrollLeft', {get: () => 0, set: () => {}});
    wheel(-120);
    assert.equal(prevented, 1, 'at the start the page scrolls instead');
});

test('the current tab opens in view and disconnecting gives the scrollbar back', () => {
    const app = tabs({current: {offsetLeft: 1000, offsetWidth: 100}});
    assert.equal(app.bar.scrollLeft, 650);
    app.instance.disconnect();
    assert.equal(app.listeners.wheel, undefined);
    assert.ok(!app.classes.has('is-scroll-managed'));
});
