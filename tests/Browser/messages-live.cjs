/** Exercise the real chat script with a simulated hidden tab and HTTP responses. */
const assert = require('node:assert/strict');
const path = require('node:path');
const {chromium} = require('playwright');

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage();
        page.setDefaultTimeout(4000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const chatUrl = 'https://openbook.test/?event=example&keep=1';
        await page.route(chatUrl, route => route.fulfill({contentType: 'text/html', body: `
            <meta name="csrf-token" content="test">
            <style>article { height: 100px }</style>
            <div id="ob-message-thread" style="height: 100px; overflow: auto"
                 data-feed-url="https://openbook.test/feed" data-read-url="/read"
                 data-last-message-id="2" data-poll-ms="60000">
                <article class="ob-message-bubble--theirs" data-message-id="1"></article>
                <article class="ob-message-bubble--theirs" data-message-id="2"></article>
            </div>
            <form id="ob-message-composer" data-ajax="1" action="/send">
                <input type="hidden" name="quoted_event_id" value="example" data-message-quoted-id>
                <textarea id="message-body"></textarea></form>
        `}));
        await page.goto(chatUrl);
        await page.evaluate(() => {
            window.read = [];
            window.feeds = [];
            window.setHidden = hidden => {
                Object.defineProperty(document, 'hidden', {configurable: true, value: hidden});
                document.dispatchEvent(new Event('visibilitychange'));
            };
            setHidden(true);
            let sent = false;
            const own = {id: '4', mine: true};
            window.fetch = async (url, options) => {
                const target = new URL(url, document.baseURI);
                if (target.pathname === '/read') {
                    read.push(JSON.parse(options.body).message_id);
                    return new Response(null, {status: 204});
                }
                if (target.pathname === '/send') {
                    sent = true;
                    return Response.json({message: own}, {status: 201});
                }
                feeds.push(target.searchParams.get('after'));
                return Response.json({messages: sent ? [{id: '3', mine: false}, own] : []});
            };
        });
        await page.addScriptTag({path: path.resolve(__dirname, '../../public/assets/js/messages-live.js')});
        const frame = () => page.evaluate(() => new Promise(resolve =>
            requestAnimationFrame(() => requestAnimationFrame(() => resolve()))));
        await frame();
        assert.deepEqual(await page.evaluate(() => read), []);
        await page.evaluate(() => setHidden(false));
        await page.waitForFunction(() => read.length && feeds.length);
        const thread = page.locator('#ob-message-thread');
        await thread.evaluate(el => { el.scrollTop = 0; });
        await page.fill('textarea', 'Risposta');
        await page.evaluate(() => document.querySelector('form').requestSubmit());
        await page.waitForSelector('[data-message-id="4"]', {state: 'attached'});
        await frame();
        assert.equal(page.url(), 'https://openbook.test/?keep=1');
        assert.equal(await page.locator('[name="quoted_event_id"]').count(), 0);
        assert.deepEqual(await page.evaluate(() => feeds), ['2', '2']);
        assert.deepEqual(await page.evaluate(() => read), ['2']);
        await thread.evaluate(el => { el.scrollTop = 200; });
        await page.waitForFunction(() => read.length === 2);
        assert.deepEqual(await page.evaluate(() => read), ['2', '3']);
        assert.deepEqual(errors, []);
        console.log('PASS: hidden tab, visible arrivals, sending while scrolled up, independent feed cursor.');
    } finally {
        await browser.close();
    }
})().catch(error => {console.error(error); process.exitCode = 1;});
