const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

// Run the actual browser script without Vue or any other global dependency.
class Element {
    constructor(select = false) {
        this.select = select;
        this.options = [];
        this.listeners = {};
        this.disabled = select;
        this.checked = false;
        this._value = '';
    }
    get value() { return this._value; }
    set value(value) {
        this._value = this.select && !this.options.some(o => o.value === value) ? '' : value;
    }
    set textContent(text) { this.text = text; if (this.select) this.options = []; }
    get textContent() { return this.text; }
    appendChild(option) { this.options.push(option); }
    addEventListener(name, callback) { this.listeners[name] = callback; }
    fire(name, event = {}) { return this.listeners[name].call(this, event); }
}
function page() {
    const ids = ['affiliateSelect', 'offerSelect', 'affiliateSearch', 'offerSearch',
        'createSaleButton', 'saleLoadStatus', 'customPayoutCheckBox', 'customPayout', 'form'];
    const elements = Object.fromEntries(ids.map(id => [id, new Element(id.endsWith('Select'))]));
    elements.createSaleButton.disabled = true;
    const requests = [];
    vm.runInNewContext(fs.readFileSync(__dirname + '/../public/js/manual-sale.js', 'utf8'), {
        document: {getElementById: id => elements[id], createElement: () => new Element()},
        fetch: (url, options) => new Promise((resolve, reject) => requests.push({url, options, resolve, reject})),
    });
    return {elements, requests};
}
const settle = () => new Promise(resolve => setImmediate(resolve));
async function respond(request, data, overrides = {}) {
    request.resolve({ok: true, redirected: false, json: async () => data, ...overrides});
    await settle();
}

test('loads affiliates without Vue, then loads offers for the selected affiliate', async () => {
    const {elements: e, requests: r} = page();
    assert.equal(r[0].url, '/sales/affiliates');
    assert.equal(r[0].options.headers.Accept, 'application/json');
    await respond(r[0], [{id: 12, name: 'Affiliate'}]);
    assert.equal(e.affiliateSelect.disabled, false);
    assert.equal(e.affiliateSelect.options[1].textContent, 'Affiliate - 12');
    assert.equal(e.createSaleButton.disabled, true);
    e.affiliateSelect.value = '12'; e.affiliateSelect.fire('change');
    assert.equal(r[1].url, '/sales/affiliate-offers/12');
    await respond(r[1], [{id: 20, name: 'Offer'}]);
    e.offerSelect.value = '20'; e.offerSelect.fire('change');
    assert.equal(e.createSaleButton.disabled, false);
    e.customPayoutCheckBox.checked = true; e.customPayoutCheckBox.fire('change');
    assert.equal(e.customPayout.disabled, false);
});

test('searches affiliates by name or ID and clears invalid offer selections', async () => {
    const {elements: e, requests: r} = page();
    await respond(r[0], [{id: 12, name: 'Alpha'}, {id: 34, name: null}]);
    e.affiliateSelect.value = '12'; e.affiliateSelect.fire('change');
    await respond(r[1], [{id: 20, name: 'Offer'}]);
    e.offerSelect.value = '20'; e.offerSelect.fire('change');
    e.affiliateSearch.value = '34'; e.affiliateSearch.fire('input');
    assert.equal(e.affiliateSelect.options.length, 2);
    assert.equal(e.affiliateSelect.value, '');
    assert.equal(e.offerSelect.disabled, true);
    assert.equal(e.createSaleButton.disabled, true);
    e.affiliateSearch.value = 'ALPHA'; e.affiliateSearch.fire('input');
    assert.equal(e.affiliateSelect.options[1].value, '12');
});

test('ignores a slow response after another affiliate is selected', async () => {
    const {elements: e, requests: r} = page();
    await respond(r[0], [{id: 12, name: 'A'}, {id: 34, name: 'B'}]);
    e.affiliateSelect.value = '12'; e.affiliateSelect.fire('change');
    e.affiliateSelect.value = '34'; e.affiliateSelect.fire('change');
    await respond(r[2], [{id: 40, name: 'Correct offer'}]);
    await respond(r[1], [{id: 20, name: 'Stale offer'}]);
    assert.equal(e.offerSelect.options[1].value, '40');
});

test('shows affiliate failures and expired sessions instead of a silent empty list', async () => {
    for (const response of [{ok: false}, {redirected: true}, {json: async () => {throw new Error('HTML login page');}}]) {
        const {elements: e, requests: r} = page();
        await respond(r[0], [], response);
        assert.equal(e.affiliateSelect.disabled, true);
        assert.match(e.saleLoadStatus.textContent, /Unable to load affiliates/);
        assert.equal(e.createSaleButton.disabled, true);
    }
});

test('shows empty offers and failed offer requests and prevents an incomplete submission', async () => {
    const {elements: e, requests: r} = page();
    await respond(r[0], [{id: 12, name: 'A'}]);
    e.affiliateSelect.value = '12'; e.affiliateSelect.fire('change');
    await respond(r[1], []);
    assert.match(e.saleLoadStatus.textContent, /no active offers/);
    e.affiliateSelect.fire('change'); r[2].reject(new Error('offline')); await settle();
    assert.match(e.saleLoadStatus.textContent, /Unable to load offers/);
    let prevented = false;
    e.form.fire('submit', {preventDefault() {prevented = true;}});
    assert.equal(prevented, true);
});
