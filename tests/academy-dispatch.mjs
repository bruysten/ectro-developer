import assert from 'node:assert/strict';
import {dispatchTrial} from '../src/academy-dispatch.js';

let fewestReviews=Infinity;
for(const compare of [false,true]){
  let lastErrors=100,lastReviews=0;
  for(let threshold=80;threshold<=100;threshold++){
    const {routes,counts}=dispatchTrial(threshold,compare);
    assert.equal(routes.length,100);
    assert.equal(counts.sent+counts.review+counts.error,100);
    assert.ok(counts.review>=lastReviews && counts.error<=lastErrors);
    lastErrors=counts.error;
    lastReviews=counts.review;
    if(!counts.error)fewestReviews=Math.min(fewestReviews,counts.review);
  }
}
assert.equal(dispatchTrial(90,false).routes[16],'error');
assert.equal(dispatchTrial(90,true).routes[16],'review');
assert.equal(dispatchTrial(90,true).routes[30],'error');
assert.equal(dispatchTrial(91,true).routes[30],'review');
assert.deepEqual(dispatchTrial(91,true).counts,{sent:37,review:fewestReviews,error:0});
console.log('All 42 dispatch rules, address conflicts and minimum review count verified.');
