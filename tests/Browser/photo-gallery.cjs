// Exercise the production markup and scripts with intercepted image responses.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const path = require('node:path');
const playwright = require('playwright');
const root = path.resolve(__dirname, '../..');
const html = execFileSync('php', [path.join(__dirname, 'fixtures/photo-gallery.php')], {encoding: 'utf8'});

(async () => {
    const browser = await playwright[process.env.BROWSER || 'chromium'].launch();
    try {
        const page = await browser.newPage({viewport: {width: 780, height: 1100}, reducedMotion: 'reduce'});
        page.setDefaultTimeout(4000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const available = new Set();
        await page.route('https://photos.example/**', route => {
            if (!available.has(route.request().url())) return route.fulfill({status: 404});
            const size = route.request().url().endsWith('/second.jpg') ? 'width="800" height="1200"' : 'width="1200" height="800"';
            return route.fulfill({contentType: 'image/svg+xml', body: `<svg xmlns="http://www.w3.org/2000/svg" ${size}/>`});
        });
        await page.setContent('<!doctype html>' + html);
        await page.addStyleTag({path: path.join(root, 'public/assets/css/app.css')});
        const album = page.locator('ob-gallery').first();
        const single = page.locator('ob-gallery').last();
        const track = album.locator('.ob-gallery__track');
        const height = async () => (await track.boundingBox()).height;
        const fullHeight = await height();
        await single.locator('img').evaluate(img => img.decode().catch(() => {}));
        for (const script of ['lightbox', 'photo-gallery']) {
            await page.addScriptTag({path: path.join(root, 'public/assets/js', script + '.js')});
        }
        await single.locator('[data-state=error]').waitFor();
        await album.locator('[data-state=error]').nth(1).waitFor();
        assert.ok(await height() < fullHeight);
        assert.equal(await single.locator('.ob-photo-status span').textContent(), 'Foto <first>');
        assert.equal(await single.locator('img').isVisible(), false);

        const first = album.locator('ob-photo').first();
        available.add('https://photos.example/first.jpg');
        const retry = first.getByRole('button', {name: 'Riprova'});
        await retry.focus();
        await page.keyboard.press('Enter');
        await first.locator('img').waitFor();
        assert.ok(await first.locator('[data-lightbox-trigger]').evaluate(el => el === document.activeElement));
        const info = first.locator('.ob-photo-exif summary');
        await info.click();
        await first.getByText('Test Camera').waitFor();
        await info.click();
        await first.locator('[data-lightbox-trigger]').focus();
        assert.ok(Math.abs(await height() - fullHeight) < 1);
        await album.locator('.ob-gallery__next').click();
        const secondRetry = album.locator('ob-photo:last-child:not([inert])').getByRole('button', {name: 'Riprova'});
        await secondRetry.focus();
        await page.keyboard.press('Enter');
        await secondRetry.waitFor();
        assert.ok(await secondRetry.evaluate(el => el === document.activeElement));
        assert.ok(Math.abs(await height() - fullHeight) < 1);
        // A portrait leaves gutters where a neighbouring landscape's shadow could bleed through.
        available.add('https://photos.example/second.jpg');
        await secondRetry.click();
        const portrait = album.locator('ob-photo:last-child img');
        await portrait.waitFor();
        assert.ok((await portrait.boundingBox()).width < (await track.boundingBox()).width);
        assert.equal(await first.evaluate(el => getComputedStyle(el).overflowX), 'clip');
        assert.notEqual(await portrait.evaluate(el => getComputedStyle(el).boxShadow), 'none');
        assert.ok(Math.abs(await height() - fullHeight) < 1);

        await page.setViewportSize({width: 375, height: 800});
        await page.waitForFunction(() => {
            const track = document.querySelector('.ob-gallery__track');
            return track.clientWidth === 375 && Math.abs(track.scrollLeft - track.clientWidth) < 1;
        });
        await page.keyboard.press('ArrowLeft');
        await album.locator('.ob-gallery__dots button:first-child[aria-current="true"]').waitFor();

        // Local previews can work even when their full-size URL fails.
        await first.locator('[data-lightbox-trigger]').evaluate(el => el.dataset.fullSrc = 'https://photos.example/full.jpg');
        await first.locator('img').click();
        const overlay = page.locator('#ob-lightbox');
        await overlay.locator('[data-state=error]').waitFor({state: 'attached'});
        available.add('https://photos.example/full.jpg');
        await overlay.getByRole('button', {name: 'Riprova'}).focus();
        await page.keyboard.press('Enter');
        await overlay.locator('img').waitFor();
        assert.ok(await overlay.locator('#ob-lightbox-close').evaluate(el => el === document.activeElement));
        await overlay.locator('summary').click();
        await overlay.getByText('Test Camera').waitFor();
        await page.keyboard.press('ArrowRight');
        assert.equal(await overlay.locator('summary').count(), 0);
        assert.ok(await overlay.locator('#ob-lightbox-close').evaluate(el => el === document.activeElement));
        await page.keyboard.press('Escape');
        assert.equal(await overlay.isVisible(), false);
        // A newly appended local image stays in the loading state until the response arrives.
        let finish;
        const delayed = new Promise(resolve => { finish = resolve; });
        await page.route('https://local.example/slow.jpg', async route => {
            await delayed;
            await route.fulfill({status: 403});
        });
        await page.evaluate(() => {
            const row = document.createElement('div');
            row.className = 'ob-post__media';
            row.innerHTML = '<ob-photo><img data-lightbox-trigger src="https://local.example/slow.jpg"></ob-photo>';
            document.body.prepend(row);
        });
        const slow = page.locator('body > .ob-post__media > ob-photo');
        await slow.locator('.ob-icon').waitFor();
        assert.equal(await slow.locator('button').isVisible(), false);
        finish();
        await slow.getByRole('button', {name: 'Riprova'}).waitFor();
        assert.equal(await slow.locator('span').isVisible(), false);
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
})();
