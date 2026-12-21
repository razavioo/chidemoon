const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require.resolve('../ops/merchant-refresh/collect-digi.cjs'), 'utf8');
async function collect(location, repeat) {
  const calls = [];
  let result;
  await vm.runInNewContext(source, {
    require: name => name === 'fs' ? { readFileSync: () => '{"1":{"provider":"digikala","product":"4","variant":"8"}}' }
      : require('../ops/merchant-refresh/resolve.cjs'),
    process: {stdout: {write: text => { result = JSON.parse(text)[0]; }}},
    AbortSignal, setTimeout: fn => fn(),
    fetch: async (url, opts) => {
      calls.push(opts);
      if (calls.length === 1 || repeat) return new Response(null, {status:307,headers:{
        location:location || url, 'set-cookie':'digicdn_cookie=example; Secure',
      }});
      return Response.json({data:{product:{id:4,status:'marketable',variants:[{id:8,status:'marketable',price:{selling_price:500}}]}}});
    },
  });
  return {result,calls};
}
(async () => {
  const success = await collect();
  assert.equal(success.result.price, 500);
  assert.equal(success.calls[1].headers.cookie, 'digicdn_cookie=example');
  assert.equal((await collect('https://example.com/')).calls.length, 1);
  const loop = await collect(null, true);
  assert.equal(loop.calls.length, 2);
  assert.equal(loop.result.error, 'http307');
  assert.equal(loop.result.time, undefined);
  console.log('Digikala session checks passed');
})();

const resolve = require('../ops/merchant-refresh/resolve.cjs');
const shelf = {provider:'digikala', product:'6702362', variant:'79716549'};
const glossy = {id:123, color:{id:167,title:'سفید براق'}, seller:{title:'shop'}, status:'marketable', price:{selling_price:500}};
const wrong = {...glossy, id:124, color:{id:2}};
assert.equal(resolve(shelf, {variants:[wrong,glossy], default_variant:wrong}, {}), '123');
assert.equal(resolve(shelf, {variants:[wrong]}, {}), shelf.variant);
assert.equal(resolve({...shelf,product:'22008635',variant:'80383837'}, {variants:[wrong,glossy]}, {}), '80383837');
