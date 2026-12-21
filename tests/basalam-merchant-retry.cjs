const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require.resolve('../ops/merchant-refresh/collect.cjs'), 'utf8');
async function collect(recover) {
  let calls = 0, rows;
  await vm.runInNewContext(source, {
    require: name => name === 'fs' ? { readFileSync: () => '{"1":{"provider":"basalam","product":"4","store":"shop"}}' }
      : require('../ops/merchant-refresh/resolve.cjs'),
    process: {stdout: {write: text => { rows = JSON.parse(text); }}},
    AbortSignal, setTimeout: fn => fn(),
    fetch: async () => {
      if (++calls === 1 || !recover) throw new DOMException('timeout', 'TimeoutError');
      return Response.json({id:4,vendor:{identifier:'shop'},is_available:true,is_saleable:true,price:500});
    },
  });
  assert.equal(calls, 2);
  assert.equal(rows.length, 1);
  return rows[0];
}
(async () => {
  assert.equal((await collect(true)).price, 500);
  assert.equal((await collect(false)).time, undefined);
  console.log('Basalam timeout checks passed');
})();
