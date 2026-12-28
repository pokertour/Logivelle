import test from 'node:test'
import assert from 'node:assert/strict'
globalThis.window = {}
const {pairs,draft} = await import('../../resources/js/parser.js')

test('logfmt keeps escaped quotes, varying values and no embedded sample secrets', () => {
    const source = 'time="2026-12-27T17:50:39Z" level=info msg="192.0.2.1 \\"GET /home\\" 200" module=lapi'
    const values=pairs(source)
    assert.deepEqual(values.map(t=>t.field),['timestamp','level','message',undefined])
    const partial=draft(source,[values[0]])
    assert.ok(partial.includes('<timestamp>'))
    assert.doesNotMatch(partial,/192|home|lapi|info/)
    const pattern=draft(source,values.slice(0,3))
    assert.ok(pattern.includes('<message>'))
    assert.equal(draft(source,[]),'')
    assert.deepEqual(pairs('msg="unterminated'),[])
})

test('manual mappings retain literal delimiters and escape PCRE punctuation', () => {
    assert.equal(draft('[a.b] hello',[{start:6,end:11,field:'message'}]),'^\\[a\\.b\\] (?<message>.+?)$')
})
