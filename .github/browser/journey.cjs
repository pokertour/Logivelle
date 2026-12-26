const { chromium } = require('playwright-core')
const assert = require('node:assert/strict')
const fs = require('node:fs/promises')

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
        await page.click('form[action="/logout"] button')
        await page.waitForURL('**/login')
        await page.goto('/reports')
        assert.equal(new URL(page.url()).pathname,'/login')
        assert.deepEqual(errors,[])
        console.log('Login, ingestion, Livewire navigation, exports, mobile and logout passed.')
    } finally { await browser.close() }
}
journey().catch(error=>{console.error(error);process.exitCode=1})
