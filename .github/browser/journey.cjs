const { chromium } = require('playwright-core')
const assert = require('node:assert/strict')
const fs = require('node:fs/promises')

async function checkParser(page) {
    await page.goto('/1/settings')
    await page.locator('.settings-stream[data-name="Docker"] a[href*="pipeline"]').click()
    await page.locator('#studio[open]').waitFor()
    assert.equal(await page.locator('.stream-context select').inputValue(),'1')
    const bench=page.locator('.workbench')
    await bench.locator('details summary').first().click()
    const filter=bench.locator('input[type=search]')
    await filter.fill('payment')
    await bench.locator('details button').filter({hasText:'Starting checkout'}).waitFor({state:'hidden'})
    await bench.locator('details button').filter({hasText:'Payment timeout'}).click()
    await page.waitForFunction(()=>document.querySelector('.workbench textarea').value.toLowerCase().includes('payment'))
    await page.locator('#studio form select').first().selectOption('regex')
    const pattern=page.locator('#studio form textarea')
    await pattern.waitFor()
    const sample=bench.locator('textarea')
    await sample.fill('time="2026-12-27T17:50:39Z" level=info msg="192.0.2.1 \\"GET /home\\" 200 3ms" module=lapi\ntime="2026-12-28T15:40:00Z" level=error msg="192.0.2.5 \\"POST /login\\" 403 25ms" module=api')
    await bench.locator('[role=status]').waitFor()
    await sample.evaluate(e=>e.setSelectionRange(6,26))
    await bench.locator('select[x-model=field]').selectOption('timestamp')
    await bench.locator('button.primary').click()
    await page.waitForFunction(()=>document.querySelector('#studio form textarea').value.includes('<timestamp>'))
    assert.ok(!(await pattern.inputValue()).includes('192.0.2'))
    await bench.getByRole('button',{name:'Map key-value fields'}).click()
    await bench.getByText('Matched · 2').waitFor()
    await bench.locator('.sample-list button').last().click()
    await bench.locator('.field-list:visible').getByText(/POST/).waitFor()
    if (process.env.SHOTS) for (const width of [1440,390,320]) {
        await page.setViewportSize({width,height:width===1440?930:1080})
        await page.waitForTimeout(300)
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),width)
        await page.locator(width===1440?'#studio':'.workbench').evaluate(e=>e.scrollIntoView())
        await page.waitForTimeout(250)
        await page.screenshot({path:process.env.SHOTS+'/parser-'+width+'.png'})
    }
    await page.setViewportSize({width:1280,height:960})
}

async function journey() {
    const baseURL = process.env.APP_URL
    assert.match(baseURL, /^http:\/\/127\.0\.0\.1:\d+$/)
    const browser = await chromium.launch({executablePath: process.env.CHROME_BIN || '/usr/bin/google-chrome'})
    try {
        const page = await browser.newPage({baseURL, reducedMotion:'reduce'})
        const errors = []
        page.on('pageerror', error => errors.push(error.message))
        const login = await page.goto('/login')
        assert.match(login.headers()['cache-control'], /no-store/)
        await page.fill('[name=email]', 'operator@example.org')
        await page.fill('[name=password]', process.env.BROWSER_PASSWORD)
        await page.click('button[type=submit],form button.primary')
        page.setDefaultTimeout(9000)
        await page.waitForURL('**/security')
        await page.click('.verification button.primary')
        await page.waitForSelector('.otp-form input.otp')
        const code = require('node:child_process').execFileSync('php',['-r',String.raw`require "vendor/autoload.php";
            $app=require "bootstrap/app.php";
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            echo (new PragmaRX\Google2FA\Google2FA())->getCurrentOtp(decrypt(App\Models\User::firstOrFail()->two_factor_secret));`],{encoding:'utf8'})
        await page.fill('.otp-form input.otp',code)
        await page.click('.otp-form button')
        await page.waitForSelector('.recovery-grid',{state:'attached'})
        const sent = await page.request.post('/api/v1/events', {
            headers:{Authorization:'Bearer '+process.env.BROWSER_STREAM},
            data:{message:'Browser verification event',level:'error'}
        })
        assert.equal(sent.status(),201)
        const mixed=await page.request.post('/api/v1/logs/batch',{
            headers:{Authorization:'Bearer sample-'+process.env.BROWSER_STREAM},
            data:{logs:[{level:'info',message:'Starting checkout'},{level:'info',message:'Backup',channel:'schedule'},{level:'warning',message:'Retrying payment'},{level:'error',message:'Payment timeout'},{level:'info',message:'GET /health',status:200}].map(e=>JSON.stringify(e))}
        })
        assert.equal(mixed.status(),201)
        await page.goto('/')
        await page.getByText('Browser verification event',{exact:false}).first().waitFor()
        await page.evaluate(()=>window.journeyMarker = true)
        await page.click('aside a[href="/reports"]')
        await page.waitForURL('**/reports')
        await page.locator('form[action="/reports/export/pdf"]').waitFor()
        assert.equal(await page.evaluate(()=>window.journeyMarker),true)
        for (const format of ['html','pdf']) {
            const [file] = await Promise.all([page.waitForEvent('download'),page.click('form[action="/reports/export/'+format+'"] button')])
            const bytes = await fs.readFile(await file.path())
            assert.ok(file.suggestedFilename().endsWith('.'+format))
            assert.ok(bytes.toString('utf8',0,20).startsWith(format==='pdf'?'%PDF-':'<!doctype html>'))
        }
        for (const width of [390,320]) {
            await page.setViewportSize({width,height:844})
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),width)
        }
        await page.click('button[aria-controls="navigation"]')
        await page.click('aside a[href="/inbox"]')
        await page.waitForURL('**/inbox')
        await page.locator('.mailbox').waitFor()
        await page.setViewportSize({width:1280,height:960})
        await page.waitForFunction(() => !!navigator.serviceWorker.controller)
        const manifest = await (await page.request.get('/manifest.webmanifest')).json()
        assert.equal(manifest.display,'standalone')
        for (const icon of manifest.icons) assert.ok((await page.request.get(icon.src)).ok())
        const screens = ['/1/integrations/1','/1/integrations/2','/admin/storage/1','/admin/users/1','/', '/inbox','/reports','/profile','/notifications','/security','/1/settings','/1/routing','/1/pipeline','/1/diagnostics','/1/incidents','/1/agents',
            ...await page.locator('aside a[href^="/admin"],aside a[href^="/1"]').evaluateAll(links=>links.map(a=>a.pathname).filter(path=>path!=="/1/data"))]
        console.log(new Set(screens).size,'screens per locale')
        for (const lang of ['en','fr']) {
            if (await page.locator('html').getAttribute('lang') !== lang) {
                await page.locator('.languages button[formaction="/language/'+lang+'"]:visible').first().click()
                await page.waitForSelector('html[lang="'+lang+'"]')
            }
            if (lang==='en') {
                await checkParser(page)
                await page.goto('/')
                await page.locator('button.event').filter({hasText:'Payment timeout'}).first().click()
                await page.getByRole('button',{name:'View context'}).click()
                if (process.env.SHOTS) {
                    await page.locator('.window-event').first().waitFor()
                    for (const width of [1440,390]) {
                        await page.setViewportSize({width,height:1040})
                        await page.waitForTimeout(500)
                        await page.screenshot({path:process.env.SHOTS+'/neighbors-'+width+'.png'})
                    }
                    await page.setViewportSize({width:1280,height:960})
                }
                await page.locator('.window-event').filter({hasText:'Retrying payment'}).click()
                await page.locator('.log-drawer h2').filter({hasText:'Retrying payment'}).waitFor()
                await page.getByRole('button',{name:'Back to results'}).click()
                await page.goto('/')
                const searchBox = page.locator('input[x-ref=query]')
                await searchBox.click()
                await searchBox.fill('level:er')
                await page.locator('#query-options button').filter({hasText:'error'}).first().click()
                assert.equal((await searchBox.inputValue()).trim(), 'level:"error"')
                await page.locator('button.event').filter({hasText:'Retrying payment'}).first().waitFor({state:'hidden'})
                await page.getByRole('button',{name:'Widget',exact:true}).click()
                await page.getByRole('button',{name:'Add · 0/8'}).click()
                const card = page.locator('.board article').first()
                await card.getByRole('button',{name:'Edit widget'}).click()
                await card.getByLabel('Widget title').fill('Checkout activity')
                await card.getByLabel('Rows').selectOption('3')
                await card.getByRole('button',{name:'Apply'}).click()
                await card.getByText('Checkout activity',{exact:false}).first().waitFor()
                await page.getByRole('button',{name:'Widget',exact:true}).click()
                if (process.env.SHOTS) {
                    for (const width of [1440,390]) {
                        await page.setViewportSize({width,height:1000})
                        await page.waitForTimeout(500)
                        await page.screenshot({path:process.env.SHOTS+'/studio-'+width+'.png'})
                    }
                    await page.setViewportSize({width:1280,height:960})
                }
                await card.getByRole('button',{name:'Edit widget'}).click()
                await card.getByRole('button',{name:'Duplicate'}).click()
                await page.locator('.board article').nth(1).waitFor()
                await page.locator('.board article').nth(1).getByRole('button',{name:/Remove/}).click()
                await page.locator('.board article').nth(1).waitFor({state:'detached'})
                for (const width of [1280,390]) {
                    await page.setViewportSize({width,height:844})
                    await page.locator(width===390 ? '.compact-dashboard>button:first-child' : '.period-picker button:has(svg)').click()
                    const dialog=page.locator('dialog[open]')
                    const dates=dialog.locator('input[type=datetime-local]')
                    await dates.last().fill('2025-01-01T10:00')
                    await dates.first().fill('2025-01-01T11:00')
                    await dialog.getByRole('button',{name:'Apply'}).click()
                    await dialog.getByRole('alert').waitFor()
                    await dates.first().fill('2025-01-01T09:00')
                    await dialog.getByRole('button',{name:'Apply'}).click()
                    await dialog.waitFor({state:'hidden'})
                    await page.locator(width===390 ? '.compact-dashboard>small' : '.period-picker small').filter({hasText:'2025-01-01'}).waitFor()
                }
                await page.goto('/inbox')
                await page.getByRole('button',{name:'Delivery history'}).click()
                await page.locator('.mailbox h2').filter({hasText:'Delivery history'}).waitFor()
                await page.locator('.mail-toolbar .tabs button').last().click()
                await page.locator('.mail-toolbar .tabs button:last-child[aria-pressed=true]').waitFor()
                const sync = async preview=>{
                    const resp=await page.request.post('/api/v1/agents/sync',{headers:{Authorization:'Bearer '+process.env.BROWSER_AGENT},
                        data:{version:'0.16.1',queued:0,dropped:0,sources:['docker:gateway'],
                            catalog:[{source:'docker:gateway',kind:'docker',name:'gateway',image:'nginx:stable',project:'Browser checkout',state:'running'}],preview}})
                    assert.ok(resp.ok())
                    return resp.json()
                }
                await sync()
                await page.goto('/admin/health')
                await page.locator('.admin-sections>button').click()
                await page.locator('#admin-sections a[href="/admin/agents"]').click()
                await page.waitForURL('**/admin/agents')
                await page.locator('.agent-row summary').first().click()
                await page.locator('.catalog-link').first().click()
                const assign=page.locator('.source-catalog dialog[open]')
                await page.waitForFunction(()=>document.querySelector('.source-catalog dialog[open] [name=preset]')?.value==='nginx')
                assert.equal(await assign.locator('[name=project]').inputValue(),'1')
                const sent=page.waitForResponse(r=>r.url().endsWith('/agents/1/preview'))
                await assign.getByText('Check source and preview').click()
                assert.ok((await sent).ok())
                const job=(await sync()).preview
                assert.equal(job.source,'docker:gateway')
                await sync({id:job.id,status:'ok',duplicate:false,lines:[{format:'nginx',level:'info',bytes:192},{format:'nginx',level:'warning',bytes:210}]})
                await assign.getByText('nginx · info · 192 B').waitFor()
                if(process.env.SHOTS) for(const width of [1440,390]){
                    await page.setViewportSize({width,height:1024})
                    await page.waitForTimeout(300)
                    await page.screenshot({path:process.env.SHOTS+'/agents-'+width+'.png'})
                }
                await page.keyboard.press('Escape')
                await page.goto('/1/settings')
                await page.getByRole('button',{name:'Add stream',exact:true}).click()
                await page.locator('dialog.stream-editor[open]').waitFor()
                await page.keyboard.press('Escape')
                await page.locator('dialog.stream-editor').waitFor({state:'detached'})
                await page.setViewportSize({width:1280,height:960})
                await page.goto('/1/data')
                if (new URL(page.url()).pathname==='/user/confirm-password') {
                    await page.fill('main input[name=password]',process.env.BROWSER_PASSWORD)
                    await page.click('main form.account-prompt button.primary')
                    await page.waitForURL('**/1/data')
                }
                const [download]=await Promise.all([page.waitForEvent('download'),page.locator('button[formaction$="/export/csv"]').click()])
                assert.match(await fs.readFile(await download.path(),'utf8'),/Payment timeout/)
                await page.goto('/admin/portability')
                await page.locator('main select').first().selectOption('2')
                await page.getByRole('button',{name:'Export settings'}).click()
                await page.evaluate(()=>Object.defineProperty(navigator,'clipboard',{value:undefined,configurable:true}))
                await page.getByRole('button',{name:'Copy',exact:true}).first().click()
                await page.locator('.feedback').filter({hasText:'Select and copy'}).waitFor()
                assert.ok(await page.locator('textarea[aria-label=JSON]').evaluate(e=>e.selectionEnd>e.selectionStart))
                await page.goto('/admin/applications')
                const apps=page.locator('main section[data-search]').first()
                await apps.getByRole('button',{name:'Delete application'}).click()
                const confirm=apps.locator('dialog[open]')
                assert.ok(await confirm.getByRole('button',{name:'Confirm'}).isDisabled())
                await confirm.getByRole('button',{name:'Cancel'}).click()
                for (const action of ['Pause ingestion','Resume ingestion']) {
                    await apps.getByRole('button',{name:action,exact:true}).click()
                    await confirm.getByRole('button',{name:'Confirm'}).click()
                    await apps.getByText(action==='Pause ingestion'?'Ingestion paused':'Ingestion enabled',{exact:true}).waitFor()
                }
                await page.goto('/1/ops/tail')
                await page.getByRole('button',{name:'Pause',exact:true}).click()
                await page.getByRole('button',{name:'Resume',exact:true}).click()
                await page.getByRole('button',{name:'Pause',exact:true}).waitFor()
                await page.goto('/1/integrations/2')
                await page.locator('main .tabs button').filter({hasText:'Laravel'}).first().click()
                await page.locator('main .tabs button[aria-pressed=true]').filter({hasText:'Laravel'}).waitFor()
                await page.goto('/')
                await page.setViewportSize({width:390,height:844})
                await page.locator('.compact-dashboard>button').nth(1).click()
                const filters=page.locator('dialog[open]')
                await filters.getByLabel('All applications').selectOption('1')
                await filters.getByLabel('All streams').selectOption('1')
                await filters.getByLabel('Levels').selectOption('warning')
                await filters.getByRole('button',{name:'Apply'}).click()
                await page.locator('.compact-dashboard b').filter({hasText:'3'}).waitFor()
                await page.locator('.compact-dashboard>button').nth(1).click()
                await filters.getByRole('button',{name:'Reset filters'}).click()
                await page.locator('.compact-dashboard b').waitFor({state:'detached'})
                await page.setViewportSize({width:1280,height:960})
                await page.goto('/1/routing')
                const panel = page.locator('.routing')
                for (const name of ['Schedule','Errors','General']) {
                    await panel.locator('input[wire\\:model="name"]').fill(name)
                    await panel.getByRole('button',{name:'Create'}).click()
                    await page.waitForFunction(n=>[...document.querySelectorAll('.routing option')].some(o=>o.text===n),name)
                }
                for (const [index,field,op,value,target] of [[0,'context.channel','is','schedule','Schedule'],[1,'level','min','error','Errors'],[2,'level','is','info','General']]) {
                    await panel.getByRole('button',{name:'Add rule'}).click()
                    const row = panel.locator('article').nth(index)
                    await row.getByLabel('Field',{exact:true}).fill(field)
                    await row.getByLabel('Operator').selectOption(op)
                    await row.getByLabel('Value').fill(value)
                    await row.getByLabel('Destination').selectOption({label:target})
                    await page.waitForTimeout(300)
                }
                await panel.getByRole('button',{name:'Publish rules'}).click()
                await panel.locator('details[wire\\:key^="rev-"]').first().waitFor()
                await panel.locator('textarea').fill('{"level":"error","message":"Backup","channel":"schedule"}\n{"level":"error","message":"Timeout"}\n{"level":"info","message":"Ready"}')
                await panel.getByText('#2 → Errors',{exact:false}).first().waitFor()
                await page.waitForFunction(()=>document.querySelector('.routing [aria-live]').textContent.includes('#3 → General'))
                await panel.getByRole('button',{name:'Move up'}).nth(1).click()
                await page.waitForFunction(()=>document.querySelector('.routing [aria-live]').textContent.includes('#1 → Errors'))
                await panel.getByRole('button',{name:'Move down'}).first().click()
                await page.waitForFunction(()=>document.querySelector('.routing [aria-live]').textContent.includes('#1 → Schedule'))
                await panel.getByText('Suggest routes',{exact:true}).click()
                await panel.getByRole('button',{name:'Analyze sample'}).click()
                await panel.getByText('Scheduler',{exact:true}).first().waitFor()
                await panel.getByText('Exclude noise',{exact:true}).click()
                await panel.getByLabel('Health checks').check()
                await panel.getByText('Reprocess history',{exact:true}).click()
                await panel.getByRole('button',{name:'Simulate'}).click()
                await panel.getByText('Estimated JSON',{exact:false}).first().waitFor()
                await page.evaluate(()=>window.scrollTo(0,0))
                if (process.env.SHOTS) await page.waitForTimeout(5000)
                if (process.env.SHOTS) for (const width of [1440,390]) {
                    await page.setViewportSize({width,height:1100})
                    await page.waitForTimeout(350)
                    await page.screenshot({path:process.env.SHOTS+'/routing-'+width+'.png'})
                }
                for (let n=0;n<5;n++) {
                    const response = await page.request.post('/api/v1/events',{
                        headers:{Authorization:'Bearer '+process.env.BROWSER_STREAM},
                        data:{message:'Checkout timed out',level:'error',context:{correlation_id:'checkout-45'}}
                    })
                    assert.ok(response.ok())
                }
                await page.goto('/1/pulse')
                await page.getByText('Browser stream',{exact:true}).last().waitFor()
                await page.getByRole('button',{name:'Pause',exact:true}).click()
                await page.getByRole('button',{name:'Resume',exact:true}).waitFor()
                await page.getByRole('button',{name:'Appearance',exact:true}).click()
                await page.locator('.lv-options select').first().selectOption('midnight')
                await page.waitForSelector('html[data-skin=midnight]')
                await page.keyboard.press('Escape')
                await page.getByRole('button',{name:'Resume',exact:true}).click()
                await page.getByRole('button',{name:'Pause',exact:true}).waitFor()
                await page.evaluate(()=>document.activeElement.blur())
                if (process.env.SHOTS) for (const route of ['pulse','overview']) {
                    if(route==='overview') {
                        require('node:child_process').execFileSync('php',['-r',String.raw`require "vendor/autoload.php";
                            $app=require "bootstrap/app.php";
                            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
                            if (DB::connection()->getDatabaseName() !== getenv("DB_DATABASE") || basename(getenv("DB_DATABASE")) !== "browser.sqlite") exit(1);
                            $issue=DB::table("issues")->first()->id;
                            $batch=[];
                            for($i=1;$i<24;$i++) for($n=0;$n<8+(($i*7)%17);$n++) {
                                $batch[]=["issue_id"=>$issue,"environment"=>"production","level"=>$n<($i%4)?"warning":($n===6?"error":"info"),"message"=>"Checkout receipt","received"=>now()->subHours($i),"payload"=>"{}"];
                            }
                            foreach(array_chunk($batch,80) as $chunk) DB::table("events")->insert($chunk);`])
                        await page.goto('/')
                    }
                    for (const width of [1440,390]) {
                        await page.setViewportSize({width,height:width===390?1100:960})
                        await page.waitForTimeout(500)
                        await page.screenshot({path:process.env.SHOTS+'/'+route+'-'+width+'.png'})
                    }
                }
                await page.goto('/')
                await page.getByRole('button',{name:'Activity calendar'}).click()
                await page.locator('.lv-calendar button').last().waitFor()
                assert.equal(await page.locator('.lv-calendar button').count(),84)
                await page.goto('/1/intelligence')
                await page.locator('[x-ref=timeline] .intel-signal').first().click()
                await page.getByLabel('Matching IDs only').check()
                await page.getByText('First linked error',{exact:true}).waitFor()
                await page.getByText(/Include nearby events/).waitFor({state:'hidden'})
                if (process.env.SHOTS) for (const width of [1440,390]) {
                    await page.setViewportSize({width,height:width===390?1450:1040})
                    await page.evaluate(()=>window.scrollTo(0,0))
                    await page.waitForTimeout(500)
                    await page.screenshot({path:process.env.SHOTS+'/intelligence-'+width+'.png'})
                }
                if (process.env.SHOTS) {
                    for (let n=0;n<10;n++) {
                        const result = await page.request.post('/api/v1/events',{
                            headers:{Authorization:'Bearer '+process.env.BROWSER_STREAM},
                            data:{message:'Resource not found',level:'warning',context:{ip:'192.0.2.5',status:404,path:'/checkout/'+n}}
                        })
                        assert.ok(result.ok())
                    }
                    await page.goto('/1/investigation')
                    for (const width of [1440,390]) {
                        await page.setViewportSize({width,height:width===390?1450:1040})
                        await page.waitForTimeout(350)
                        await page.screenshot({path:process.env.SHOTS+'/investigation-'+width+'.png'})
                    }
                }
            }
            for (const path of new Set(screens)) {
                const response = await page.goto(path)
                assert.ok(response.ok(),path+' '+response.status())
                assert.equal(new URL(page.url()).pathname,path)
                if (path === '/admin/health') assert.equal(await page.title(),lang==='en'?'Instance health · Logivelle':'Santé de l’instance · Logivelle')
                assert.equal(await page.locator('main').count(),1,path)
                assert.equal(await page.locator('html').getAttribute('lang'),lang)
                for (const width of [1440,390,320]) {
                    await page.setViewportSize({width,height:900})
                    await page.evaluate(()=>document.fonts.ready.then(()=>true))
                    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),width,lang+' '+path+' '+width)
                    if (process.env.SHOTS && lang==='en' && path==='/1/ops/volume' && width!==320)
                        await page.screenshot({path:process.env.SHOTS+'/volumes-'+width+'.png',fullPage:true})
                    if (process.env.SHOTS && lang==='en' && path==='/admin/health' && width!==320)
                        await page.screenshot({path:process.env.SHOTS+'/health-'+width+'.png'})
                }
                await page.setViewportSize({width:1280,height:960})
            }
        }
        await page.goto('/1/incidents')
        await page.locator('button[wire\\:click="previewResolution"]').click()
        const resolution = page.locator('dialog[aria-labelledby=resolve-title][open]')
        await resolution.waitFor()
        await resolution.locator('input[value=all]').check()
        if (process.env.SHOTS) for (const width of [1440,390,320]) {
            await page.setViewportSize({width,height:width===1440?930:850})
            await page.waitForTimeout(400)
            assert.equal(await resolution.evaluate(e=>e.scrollWidth<=e.clientWidth),true)
            await page.screenshot({path:process.env.SHOTS+'/resolution-'+width+'.png'})
        }
        await resolution.locator('button.primary').click()
        await resolution.waitFor({state:'detached'})
        await page.locator('button[wire\\:click="previewResolution"]').click()
        await resolution.waitFor()
        assert.equal(await resolution.locator('strong').last().textContent(),'0')
        await page.keyboard.press('Escape')
        await resolution.waitFor({state:'detached'})
        await page.goto('/')
        await page.focus('.skip-main')
        await page.keyboard.press('Enter')
        assert.ok(await page.locator('.page-content:focus').count())
        await page.context().setOffline(true)
        try {
            const offline = await page.goto('/reports')
            assert.equal(offline.status(),503)
            assert.equal(offline.headers()['cache-control'],'no-store')
            assert.equal(await page.locator('main').count(),0)
        } finally { await page.context().setOffline(false) }
        await page.goto('/')
        await page.click('form[action="/logout"] button')
        await page.waitForURL('**/login')
        await page.goto('/reports')
        assert.equal(new URL(page.url()).pathname,'/login')
        assert.deepEqual(errors,[])
        console.log('Login, ingestion, Livewire navigation, exports, mobile and logout passed.')
    } finally { await browser.close() }
}
journey().catch(error=>{console.error(error);process.exitCode=1})
