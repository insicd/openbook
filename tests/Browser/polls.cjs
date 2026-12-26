/** Browser checks against production Blade, JS and CSS; no application DB. */
const assert = require('node:assert/strict');
const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const playwright = require('playwright');
const root = path.resolve(__dirname, '../..');
const fixture = JSON.parse(execFileSync('php', [path.join(__dirname, 'fixtures/polls.php')], {cwd: root, encoding: 'utf8'}));
const files = ['first', 'second', 'third'].map(name => ({
    name: name + '.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64'),
}));
let votes = 0;
const server = http.createServer((request, response) => {
    const url = new URL(request.url, 'http://localhost');
    if (url.pathname.startsWith('/assets/')) {
        const file = {
            '/assets/location.js': 'js/location-picker.js',
            '/assets/emoji.js': 'js/emoji-picker.js',
            '/assets/emoji-data.js': 'js/emoji-data.js',
            '/assets/vendor/composer/editor.min.js': 'vendor/composer/editor.min.js',
            '/assets/app.css': 'css/app.css',
            '/assets/polls.js': 'js/polls.js',
            '/assets/composer.js': 'js/poll-composer.js',
            '/assets/shared-composer.js': 'js/composer.js',
            '/assets/shortcut.js': 'js/compose-shortcut.js',
        }[url.pathname];
        if (!file) { response.writeHead(404).end(); return; }
        response.setHeader('Content-Type', file.endsWith('.css') ? 'text/css' : 'text/javascript');
        response.end(fs.readFileSync(path.join(root, 'public/assets', file)));
        return;
    }
    if (request.method === 'POST') {
        request.resume();
        votes++;
        setTimeout(() => {
            response.setHeader('Content-Type', 'application/json');
            response.end(JSON.stringify({html: fixture.confirmed, message: 'Vote recorded.'}));
        }, 80);
        return;
    }
    const origin = `http://127.0.0.1:${server.address().port}`;
    if (url.pathname.includes('/sondaggio/votanti')) {
        const option = url.pathname.split('/').at(-1);
        const content = fixture.voters[option] || Object.values(fixture.voters)[0];
        response.setHeader('Content-Type', 'text/html; charset=utf-8');
        response.end(`<!DOCTYPE html><html lang="en"><head><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/assets/app.css"></head><body><main class="ob-shell">${content}</main></body></html>`.replaceAll('http://openbook.test', origin));
        return;
    }
    const poll = url.pathname === '/poll-voted' ? fixture.confirmed : (url.searchParams.has('poll_results') ? fixture.results : fixture.poll);
    const modal = url.pathname === '/modal' ? `<a href="/home" data-compose-trigger data-compose-home="0">New post</a>
        <a href="/posts/plain/modifica" data-edit-post data-edit-action="/posts/plain" data-edit-body="Plain text" data-edit-sensitive="1" data-edit-visibility="followers" data-edit-location-id="1234" data-edit-location-label="Test City">Edit plain</a>
        <div id="ob-compose-modal" class="ob-compose-modal" role="dialog" hidden><div class="ob-compose-modal__dialog"><button data-compose-modal-close>Close</button>
        ${fixture.composer.replaceAll('browser', 'modal_composer')}
        </div></div>` : '';

    response.setHeader('Content-Type', 'text/html; charset=utf-8');
    response.end(`<!DOCTYPE html><html lang="en"><head><meta name="viewport" content="width=device-width,initial-scale=1">
        <link rel="stylesheet" href="/assets/app.css"></head><body><main class="ob-shell"><article class="ob-card">
        <h1>Meet up</h1>${url.pathname.startsWith('/poll') ? '' : (url.pathname === '/unverified' ? fixture.unverifiedComposer : (modal || fixture.composer))}
        ${poll}<div class="ob-post__actions">♡ 0　♧ 0　♧ 0</div></article></main><script src="/assets/shared-composer.js" defer></script><script src="/assets/composer.js" defer></script><script src="/assets/polls.js" defer></script><script src="/assets/shortcut.js" defer></script>
        <script src="/assets/location.js" defer></script>
        <script src="/assets/emoji-data.js" defer></script><script src="/assets/emoji.js" defer></script>
        </body></html>`.replaceAll('http://openbook.test', origin));
});
(async () => {
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    let browser;
    try {
        const options = {headless: true};
        if (process.env.BROWSER_EXECUTABLE_PATH) options.executablePath = process.env.BROWSER_EXECUTABLE_PATH;
        browser = await playwright[process.env.BROWSER_TYPE || 'chromium'].launch(options);
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const origin = `http://127.0.0.1:${server.address().port}`;
        for (const viewport of [{width: 1280, height: 900}, {width: 375, height: 812}]) {
            await page.setViewportSize(viewport);
            await page.goto(origin + '/unverified');
            assert.equal(await page.locator('[data-composer]').count(), 0);
            await page.goto(origin);
            await page.locator('[data-composer-toggle="browser-panel-media"]').click();
            const upload = page.locator('input[type=file]');
            const descriptions = page.locator('textarea[name="alt_texts[]"]');
            assert.equal(await descriptions.count(), 0);
            await upload.setInputFiles(files.slice(0, 2));
            await descriptions.nth(1).fill('Second');
            await upload.setInputFiles(files.slice(2));
            assert.equal(await page.locator('[data-attachment-list] img').count(), 3);
            await descriptions.last().fill('Third');
            const remove = page.locator('[data-attachment-list] button');
            await remove.nth(1).click();
            assert.deepEqual(await upload.evaluate(input => {
                const data = new FormData(input.form);
                return [data.getAll('images[]').map(file => file.name), data.getAll('alt_texts[]')];
            }), [['first.png', 'third.png'], ['', 'Third']]);
            await remove.first().click();
            await remove.first().click();
            assert.equal(await descriptions.count(), 0);

            const composer = page.locator('[data-poll-composer]');
            const togglePoll = page.locator('[data-composer-toggle="browser-panel-poll"]');
            assert.equal(await composer.isHidden(), true);
            const idleColor = await togglePoll.evaluate(node => getComputedStyle(node).color);
            await togglePoll.hover();
            assert.equal(await togglePoll.evaluate(node => getComputedStyle(node).color), idleColor);
            await togglePoll.click();
            assert.equal(await togglePoll.getAttribute('aria-expanded'), 'true');
            const fields = composer.locator('[data-poll-option-input]');
            await fields.first().fill('Preserved');
            const toggleWarning = page.locator('[data-composer-toggle="browser-panel-cw"]');
            const warning = page.locator('[data-composer-fill="cw"]');
            const reason = page.locator('[name="content_warning"]');
            const warningFields = () => warning.evaluate(box => {
                const data = new FormData(box.form);
                return [data.getAll('sensitive').at(-1), data.get('content_warning')];
            });
            await toggleWarning.click();
            assert.deepEqual(await warningFields(), ['0', null]);
            await warning.check();
            assert.deepEqual(await warningFields(), ['1', '']);
            await toggleWarning.click();
            assert.equal(await toggleWarning.evaluate(node => node.classList.contains('is-filled')), true);
            await toggleWarning.click();
            await reason.fill('Spoiler');
            await warning.uncheck();
            assert.equal(await reason.isHidden(), true);
            assert.deepEqual(await warningFields(), ['0', null]);
            await warning.check();
            assert.deepEqual(await warningFields(), ['1', 'Spoiler']);
            await warning.uncheck();
            assert.equal(await composer.isHidden(), true);
            assert.equal(await togglePoll.getAttribute('aria-expanded'), 'false');
            await togglePoll.click();
            assert.equal(await fields.first().inputValue(), 'Preserved');
            assert.equal(await togglePoll.evaluate(node => node.classList.contains('is-filled')), true);
            assert.equal(await fields.count(), 2);
            await page.locator('.ProseMirror').fill('When do we meet?');
            await fields.first().fill('Saturday');
            await togglePoll.click();
            await page.locator('.ob-composer__submit').click();
            assert.equal(await composer.isVisible(), true);
            assert.equal(await togglePoll.getAttribute('aria-expanded'), 'true');
            await fields.first().fill('💪'.repeat(50));
            assert.equal(await fields.first().evaluate(field => field.validity.valid), true);
            await fields.first().fill('a'.repeat(51));
            assert.equal(await fields.first().evaluate(field => field.validity.valid), false);
            await fields.first().fill('Saturday');
            await fields.nth(1).fill('Sunday');
            while (await fields.count() < 6) await composer.locator('[data-poll-option-add]').click();
            assert.equal(await composer.locator('[data-poll-option-add]').isDisabled(), true);
            await composer.locator('[data-poll-option-remove]').last().click();
            assert.equal(await fields.count(), 5);
            assert.equal(await composer.locator('[data-poll-option-add]').isEnabled(), true);
            const ids = await fields.evaluateAll(nodes => nodes.map(node => node.id));
            assert.equal(new Set(ids).size, ids.length);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            if (process.env.POLL_SCREENSHOTS) {
                await page.screenshot({path: path.join(process.env.POLL_SCREENSHOTS, `polls-${viewport.width}.png`), fullPage: true});
            }
            await composer.locator('[data-poll-composer-clear]').click();
            assert.equal(await fields.count(), 2);
            assert.equal(await composer.isHidden(), true);
            assert.equal(await togglePoll.getAttribute('aria-expanded'), 'false');
            assert.equal(await togglePoll.evaluate(node => node.classList.contains('is-filled')), false);
            const poll = page.locator('[data-poll-id]');
            await poll.locator('input[name="choices[]"]').first().check();
            const toggle = poll.locator('[data-poll-results-toggle]');
            await toggle.click();
            assert.equal(await poll.getAttribute('data-poll-results'), '1');
            assert.equal(await poll.locator('input[name="choices[]"]').first().isDisabled(), true);
            await toggle.click();
            assert.equal(await poll.locator('input[name="choices[]"]').first().isChecked(), true);
            assert.equal(await poll.locator('input[name="choices[]"]').first().isEnabled(), true);
        }
        await page.evaluate(() => {
            const form = document.querySelector('[data-poll-form]');
            const button = document.querySelector('[data-poll-submit]');
            button.click();
            button.click();
        });
        await page.getByText('Vote recorded.', {exact: false}).first().waitFor();
        assert.equal(votes, 1);
        assert.equal(await page.locator('[data-poll-form]').count(), 0);
        assert.equal(await page.locator('.ob-poll__choice').count(), 1);
        assert.equal(await page.locator('[data-poll-confirmed]').evaluate(node => document.activeElement === node), true);
        assert.equal(await page.locator('[data-poll-confirmed]').evaluate(node => getComputedStyle(node).outlineStyle), 'none');
        assert.equal(await page.locator('[data-poll-id]').evaluate(node => getComputedStyle(node).outlineStyle), 'none');
        for (const width of [1280, 375]) {
            await page.setViewportSize({width, height: 900});
            await page.goto(origin + '/poll-voted');
            const summary = page.locator('.ob-poll__summary');
            assert.match(await summary.locator('time').textContent(), /You voted on/);
            assert.equal(await summary.locator('.ob-poll__confirmed').evaluate(node => getComputedStyle(node).fontSize),
                await summary.locator('.ob-poll__total').evaluate(node => getComputedStyle(node).fontSize));
            if (width === 1280) {
                const left = await summary.locator('.ob-poll__confirmed').boundingBox();
                const right = await summary.locator('.ob-poll__total').boundingBox();
                assert.ok(Math.abs(left.y - right.y) < 2);
                assert.ok(right.x > left.x + left.width);
            }
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            if (process.env.POLL_SCREENSHOTS) await page.screenshot({path: path.join(process.env.POLL_SCREENSHOTS, `poll-voted-${width}.png`), fullPage: true});
        }
        const passiveVotes = votes;
        await page.waitForTimeout(1200);
        assert.equal(votes, passiveVotes);
        await page.goto(origin + '/modal');
        const modal = page.locator('#ob-compose-modal');
        // A server-side validation error renders a draft as the form's native reset values.
        await modal.locator('form').evaluate(form => {
            form.elements.body.defaultValue = 'Rejected draft';
            form.elements.visibility.dataset.defaultVisibility = 'followers';
            form.elements.visibility.querySelector('[value="public"]').defaultSelected = true;
        });
        await page.locator('[data-compose-trigger]').click();
        await modal.locator('[data-composer-toggle$="panel-poll"]').click();
        await modal.locator('[data-poll-option-add]').click();
        assert.equal(await modal.locator('[data-poll-option-input]').count(), 3);
        await page.keyboard.press('Escape');
        await page.locator('[data-edit-post]').click();
        assert.equal(await modal.locator('[data-poll-composer]').isHidden(), true);
        const editWarning = modal.locator('[data-composer-fill="cw"]');
        const editReason = modal.locator('[name="content_warning"]');
        assert.equal(await editWarning.isChecked(), true);
        assert.equal(await editReason.isVisible(), true);
        assert.equal(await editReason.inputValue(), '');
        await editReason.fill('Spoiler');
        const editNames = await modal.locator('form').evaluate(form => Array.from(new FormData(form).keys()));
        assert.equal(editNames.some(name => name.startsWith('poll')), false);
        const body = modal.locator('[data-composer-body]');
        const editor = modal.locator('.ProseMirror');
        const locationId = () => body.evaluate(field => new FormData(field.form).get('location_id'));
        assert.equal(await body.inputValue(), 'Plain text');
        assert.equal(await locationId(), '1234');
        await page.evaluate(() => {
            navigator.geolocation.getCurrentPosition = success => { window.completeLocation = success; };
        });
        await modal.locator('[data-location-current]').click();
        await page.keyboard.press('Escape');
        await page.locator('[data-compose-trigger]').click();
        assert.equal(await editWarning.isChecked(), false);
        assert.equal(await editReason.isDisabled(), true);
        assert.equal(await editReason.inputValue(), '');
        assert.equal(await modal.locator('[data-composer-toggle$="panel-poll"]').isVisible(), true);
        assert.equal(await modal.locator('[data-poll-composer]').isHidden(), true);
        assert.equal(await modal.locator('[data-poll-option-input]').count(), 2);
        assert.equal(await modal.locator('[data-poll-composer-fields]').isDisabled(), false);
        const requested = await page.evaluate(() => {
            const original = window.fetch;
            let sent = false;
            window.fetch = () => { sent = true; return Promise.resolve({ok: false}); };
            window.completeLocation({coords: {latitude: 1, longitude: 2}});
            window.fetch = original;
            return sent;
        });
        assert.equal(requested, false);
        assert.equal(await locationId(), '');
        assert.equal(await body.inputValue(), '');
        assert.equal(await modal.locator('[name="visibility"]').inputValue(), 'followers');
        await editor.waitFor();
        await modal.locator('[data-emoji-target]').click();
        await page.locator('.ob-emoji-picker__emoji').first().click();
        assert.notEqual(await body.inputValue(), '');
        await page.keyboard.press('Escape');
        assert.equal(await modal.isVisible(), true);
        assert.equal(await page.locator('.ob-emoji-picker').isHidden(), true);
        await page.keyboard.press('Escape');
        await page.locator('[data-compose-trigger]').click();
        await editor.click();
        await page.keyboard.type('One');
        await page.keyboard.press('Enter');
        await page.keyboard.type('Two');
        await page.keyboard.press('Shift+Enter');
        await page.keyboard.type('Three');
        await page.keyboard.press('Enter');
        await page.keyboard.press('Enter');
        await page.keyboard.type('Four');
        assert.equal(await body.inputValue(), 'One\nTwo\nThree\n\nFour');
        assert.equal(await editor.locator('p').count(), 1);
        await editor.fill('');
        await editor.click();
        await editor.evaluate(element => {
            const data = new DataTransfer();
            data.setData('text/plain', 'One\r\nTwo\n\nThree');
            data.setData('text/html', '<b>Ignored</b>');
            element.dispatchEvent(new ClipboardEvent('paste', {clipboardData: data, bubbles: true, cancelable: true}));
        });
        assert.equal(await body.inputValue(), 'One\nTwo\n\nThree');
        await page.keyboard.press('Enter');
        await page.keyboard.press('ControlOrMeta+b');
        await page.keyboard.type('Bold');
        await page.keyboard.press('Enter');
        await page.keyboard.press('Enter');
        await page.keyboard.type('Plain');
        assert.equal(await body.inputValue(), 'One\nTwo\n\nThree\n**Bold**\n\nPlain');
        await editor.fill('');
        await editor.scrollIntoViewIfNeeded();
        await editor.evaluate(element => {
            const transfer = new DataTransfer();
            transfer.setData('text/plain', 'Text only');
            transfer.setData('text/html', '<a href="https://example.test/">Other content</a>');
            const box = element.getBoundingClientRect();
            element.dispatchEvent(new DragEvent('drop', {
                dataTransfer: transfer, clientX: box.left + 10, clientY: box.top + 10,
                bubbles: true, cancelable: true,
            }));
        });
        assert.equal(await body.inputValue(), 'Text only');
        await editor.fill('Uso <esempio> e &copy;');
        assert.equal(await body.inputValue(), 'Uso \\<esempio> e \\&copy;');
        await editor.fill('');
        await page.keyboard.press('Escape');
        await page.locator('[data-compose-trigger]').click();
        await editor.click();
        await page.keyboard.press('ControlOrMeta+z');
        assert.equal(await body.inputValue(), '');
        for (const width of [1280, 375]) {
            await page.setViewportSize({width, height: 900});
            await page.goto(origin + '/poll');
            const actions = page.locator('.ob-poll__actions');
            assert.equal(await actions.getByRole('button', {name: 'Vote', exact: true}).count(), 1);
            assert.equal(await actions.getByRole('link', {name: 'Preview results'}).count(), 1);
            assert.equal(await actions.getByRole('link', {name: 'Answer details'}).count(), 1);
            assert.equal(await page.locator('.ob-poll').evaluate(node => getComputedStyle(node).borderBottomWidth), '0px');
            const info = page.locator('.ob-poll__info');
            await page.locator('h1').click();
            assert.equal(await info.locator('[role="note"]').isVisible(), false);
            if (process.env.POLL_SCREENSHOTS) await page.screenshot({path: path.join(process.env.POLL_SCREENSHOTS, `poll-actions-${width}.png`), fullPage: true});
            await info.locator('summary').focus();
            assert.match(await info.locator('summary').getAttribute('title'), /Your vote cannot be changed/);
            await page.keyboard.press('Enter');
            assert.equal(await info.getAttribute('open'), '');
            assert.equal(await info.locator('[role="note"]').isVisible(), true);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        }
        const touch = await browser.newPage({viewport: {width: 375, height: 812}, hasTouch: true, isMobile: true});
        await touch.goto(origin);
        const pollButton = touch.locator('[data-composer-toggle$="-panel-poll"]');
        const color = button => button.evaluate(node => getComputedStyle(node).color);
        const idle = await color(pollButton);
        await pollButton.tap();
        assert.notEqual(await color(pollButton), idle);
        await pollButton.tap();
        assert.equal(await color(pollButton), idle);
        await touch.locator('[data-composer-toggle$="-panel-media"]').tap();
        await touch.locator('input[type=file]').setInputFiles(files.slice(0, 1));
        await touch.locator('[data-composer-toggle$="-panel-location"]').tap();
        await touch.evaluate(() => {
            navigator.geolocation.getCurrentPosition = success => success({coords: {latitude: 1, longitude: 2}});
            window.fetch = async () => ({ok: true, json: async () => ({location: {id: 123, label: 'Test City'}})});
        });
        await touch.locator('[data-location-current]').tap();
        await touch.waitForFunction(() => document.querySelector('[data-location-id]').value === '123');
        assert.equal(await color(pollButton), idle);
        assert.equal(await pollButton.getAttribute('aria-expanded'), 'false');
        assert.equal(await touch.locator('[data-poll-option-input]:required').count(), 0);
        assert.deepEqual(await pollButton.evaluate(button => new FormData(button.form).getAll('poll[options][]')), ['', '']);
        await touch.goto(origin + '/poll');
        await touch.locator('.ob-poll__info summary').tap();
        assert.equal(await touch.locator('.ob-poll__info-panel').isVisible(), true);
        await touch.locator('.ob-poll__info summary').tap();
        assert.equal(await touch.locator('.ob-poll__info-panel').isVisible(), false);
        await touch.close();
        const plain = await browser.newPage({javaScriptEnabled: false});
        await plain.goto(origin);
        assert.equal(await plain.locator('[data-poll-composer]').isVisible(), true);
        await plain.locator('[data-poll-results-toggle]').click();
        assert.equal(await plain.locator('[data-poll-id]').getAttribute('data-poll-results'), '1');
        await plain.locator('[data-poll-results-toggle]').click();
        assert.equal(await plain.locator('[data-poll-id]').getAttribute('data-poll-results'), '0');
        for (const width of [1280, 375]) {
            await plain.setViewportSize({width, height: 900});
            await plain.goto(origin + '/posts/question/sondaggio/votanti');
            const tabs = plain.locator('.ob-poll-voters__tabs a');
            assert.equal(await tabs.count(), 2);
            await tabs.nth(1).focus();
            const destination = await tabs.nth(1).evaluate(link => link.href);
            await plain.keyboard.press('Enter');
            await plain.waitForURL(destination);
            assert.equal(await plain.locator('.ob-poll-voters__tabs [aria-current="page"] bdi').textContent(), 'Sunday');
            assert.equal(await plain.locator('[data-poll-voters] .ob-suggestion').count(), 25);
            await plain.locator('a[rel="next"]').click();
            assert.equal(new URL(plain.url()).searchParams.get('page'), '2');
            assert.equal(await plain.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            if (process.env.POLL_SCREENSHOTS) await plain.screenshot({path: path.join(process.env.POLL_SCREENSHOTS, `voters-${width}.png`), fullPage: true});
        }
        assert.deepEqual(errors, []);
        console.log('Polls: composer limits/Unicode, desktop/mobile layout, results toggle, vote confirmation and native links and author tabs/pagination passed.');
    } finally {
        if (browser) await browser.close();
        await new Promise(resolve => server.close(resolve));
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
