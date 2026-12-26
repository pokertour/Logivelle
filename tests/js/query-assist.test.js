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

test('edit a quoted value in place and preserve the next clause',()=>{
    const result=complete('tags.route:"sign out" AND level:error',{'tags.route':['sign in']},17)[0];
    assert.equal(result.text,'tags.route:"sign in" AND level:error');
    assert.equal(result.caret,20);
    assert.equal(complete('rou AND env:test',{'tags.route':[]},3)[0].text,'tags.route: AND env:test');
    assert.equal(complete('status:>=5',{status:['500','bad']})[0].text,'status:>=500 ');
    assert.equal(complete('-env!=pr',{env:['prod']})[0].text,'-env!="prod" ');
});
