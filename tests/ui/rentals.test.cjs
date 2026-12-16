const {test} = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {JSDOM} = require('jsdom');

const asset = name => readFileSync(join(__dirname, '../../assets', name), 'utf8');
for (const file of ['rooms-for-rent-pt.html', 'rooms-for-rent.html']) {
  test(file + ' starts with available rooms and filters the whole inventory', () => {
    const dom = new JSDOM(asset(file), {runScripts: 'outside-only'});
    const doc = dom.window.document;
    const rooms = JSON.parse(doc.querySelector('#rental-data').textContent).rooms;
    const numbers = list => list.map(r => r.number).sort((a, b) => a - b);
    const visible = () => [...doc.querySelectorAll('.room-card:not([hidden])')]
      .map(card => Number(card.id.slice(5))).sort((a, b) => a - b);
    const available = rooms.filter(r => r.available);
    const unavailable = rooms.filter(r => !r.available);
    const all = Array.from({length: 15}, (_, i) => i + 1);
    assert.deepEqual(numbers(rooms), all);
    assert.deepEqual(visible(), numbers(available));
    dom.window.eval(asset('rentals.js'));
    const status = key => doc.querySelector('[data-availability="' + key + '"]');
    const bathroom = key => doc.querySelector('[data-filter="' + key + '"]');
    assert.equal(status('available').getAttribute('aria-pressed'), 'true');
    assert.deepEqual(visible(), numbers(available));
    for (const [key, subset] of [['unavailable', unavailable], ['all', rooms], ['available', available]]) {
      status(key).click();
      assert.deepEqual(visible(), numbers(subset));
      assert.equal(status(key).getAttribute('aria-pressed'), 'true');
      for (const type of ['private', 'shared']) {
        bathroom(type).click();
        assert.deepEqual(visible(), numbers(subset.filter(r => r.bathroom === type)));
      }
      bathroom('shared').click();
      assert.deepEqual(visible(), numbers(subset));
    }
    assert.equal(doc.querySelectorAll('.is-unavailable .room-status').length, unavailable.length);
    dom.window.close();
  });
}
