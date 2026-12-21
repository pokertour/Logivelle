import test from 'node:test';
import assert from 'node:assert/strict';
import {complete} from '../../resources/js/query-assist.js';
test('query suggestions preserve previous terms, negation and quoting',()=>{
    const fields={'tags.route':['sign in','a"b']};
    assert.equal(complete('level:error AND -tags.r',fields)[0].text,'level:error AND -tags.route:');
    assert.equal(complete('level:error AND -tags.route:si',fields)[0].text,'level:error AND -tags.route:"sign in" ');
    assert.equal(complete('tags.route:a',fields)[0].text,'tags.route:"a\\"b" ');
    assert.deepEqual(complete('constructor:',fields),[]);
});
