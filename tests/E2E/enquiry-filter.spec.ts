import { expect, test } from '@playwright/test';
import { credentials, signIn } from './helpers';

/**
 * DEC-123 / DEC-124 (owner 09-10): the Enquiry Filter — every filter a Select2 multi-select, the date range one flatpickr
 * range picker, empty filters disabled, the eligible count in the filter card header, and every change updating the
 * count, the cascading choices and the AG Grid list at once. Needs E2E_USER / E2E_PASSWORD (an account with sls.enqr.vw).
 */
test('filters are Select2 / flatpickr, cascade and update the count and list live', async ({ page }) => {
    test.skip(!credentials.user || !credentials.password, 'Set E2E_USER and E2E_PASSWORD.');
    await signIn(page);
    await page.goto('admin/sales/enquiry-filter', { waitUntil: 'domcontentloaded' });

    const form = page.locator('#enqFilterForm');
    await expect(form.locator('.select2-container')).toHaveCount(15, { timeout: 30_000 });
    expect(await form.locator('select[multiple]:not(.select2-hidden-accessible)').count(), 'no plain list boxes').toBe(0);
    expect(await page.evaluate(() => (document.querySelector('#f_enquiry_date') as any)?._flatpickr?.config.mode)).toBe('range');
    await expect(page.locator('#enqFilterGrid .ag-row').first()).toBeVisible({ timeout: 30_000 });

    // every disabled filter has nothing to offer
    const disabledEmpty = await page.$$eval('#enqFilterForm select[data-filter-key]', (sels) =>
        sels.filter((s) => (s as HTMLSelectElement).disabled).every((s) => (s as HTMLSelectElement).options.length === 0));
    expect(disabledEmpty).toBe(true);

    // pick the first stage → the count changes and the list follows
    const count = page.locator('#enqCount');
    const before = await count.textContent();
    const stage = await page.$eval('#f_stage option', (o) => (o as HTMLOptionElement).value);
    await page.locator('#f_stage + .select2 .select2-selection').click();
    await page.keyboard.type(stage);
    await page.keyboard.press('Enter');
    await page.keyboard.press('Escape');
    await expect(count).not.toHaveText(before ?? '', { timeout: 30_000 });
    await expect(page.locator('#enqListCount')).toHaveText((await count.textContent()) ?? '');

    // the cascade keeps the chosen value listed and Reset brings the full count back
    expect(await page.$$eval('#f_stage option:checked', (o) => o.length)).toBe(1);
    await page.locator('#enqFilterReset').click();
    await expect(count).toHaveText(before ?? '', { timeout: 30_000 });
});
