import test from 'node:test'
import assert from 'node:assert/strict'
import {readFileSync} from 'node:fs'
import {runInNewContext} from 'node:vm'

test('push opens the closed report period and only accepts a local report destination', () => {
    const context = {self: {addEventListener() {}}}
    runInNewContext(readFileSync(new URL('../../public/sw.js',import.meta.url),'utf8'),context)
    assert.equal(context.destination({project:1,report:'weekly|2028-03-06|1'}),'/reports?application=1&cadence=weekly&date=2028-03-06&compare=1')
    assert.equal(context.destination({project:1,report:'https://example.org'}),'/1')
    assert.equal(context.destination({project:2,monitor:true}),'/2/ops/monitors')
})
