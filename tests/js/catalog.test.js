import test from 'node:test'
import assert from 'node:assert/strict'
import {sourceCatalog} from '../../resources/js/catalog.js'

test('page through 121 sources and clamp after a refresh', () => {
    const catalog = sourceCatalog()
    const rows = Array.from({length:121}, (_,i) => ({
        name:'worker'+i, source:'unit:'+i, kind:'journald', ignored:false
    }))
    catalog.$root = {dataset:{inventory: JSON.stringify(rows)}}
    catalog.reload()
    catalog.page = 16
    assert.deepEqual(catalog.visible.map(r=>r.name), ['worker120'])
    rows[120].ignored = true
    catalog.$root.dataset.inventory = JSON.stringify(rows)
    catalog.reload()
    assert.equal(catalog.page, 15)
    assert.equal(catalog.visible.length, 8)
    catalog.switchTab(true)
    assert.equal(catalog.visible[0].name, 'worker120')
})

test('combine type and multi-word search without leaking ignored results', () => {
    const catalog = sourceCatalog()
    catalog.$root = {dataset:{inventory:JSON.stringify([
        {source:'compose:shop/web/1', kind:'docker', info:'nginx:1.28', ignored:false},
        {source:'unit:shop-nginx.service', kind:'journald', ignored:false},
        {source:'compose:shop/nginx/2', kind:'docker', ignored:true}
    ])}}
    catalog.reload()
    catalog.q = '  NGINX shop '
    catalog.filter = 'docker'
    assert.deepEqual(catalog.results.map(r=>r.source), ['compose:shop/web/1'])
    catalog.q = 'missing'
    assert.equal(catalog.visible.length, 0)
    catalog.resetFilters()
    assert.equal(catalog.results.length, 2)
})

test('suggest a parser by image and never guess between two applications', () => {
    const catalog=sourceCatalog()
    const options=[{value:'1',textContent:'Shop'}]
    catalog.$refs={assign:{showModal(){},querySelector(){return {reset(){},options}}}}
    const row={source:'docker:web',kind:'docker',name:'web',image:'registry.local:5000/web/nginx:stable',project:'shop'}
    catalog.assignSource(row)
    assert.equal(catalog.preset,'nginx')
    assert.equal(catalog.project,'1')
    options.push({value:'2',textContent:'nginx'})
    catalog.assignSource(row)
    assert.equal(catalog.project,'')
    catalog.assignSource({...row,image:'unrecognized'})
    assert.equal(catalog.preset,'auto')
})
