import { defineConfig, devices } from '@playwright/test';

/**
 * End-to-end tests (DEC-095 #34, to-do W18m / Q3). Dev-only; runs against a running local app, never UAT / production.
 *
 *   npm i -D @playwright/test && npx playwright install chromium firefox webkit     (once)
 *   E2E_BASE_URL=http://localhost/xlrm/public E2E_USER=… E2E_PASSWORD=… npx playwright test
 *
 * Use a dedicated test account; credentials only from the environment, never committed.
 */
export default defineConfig({
    testDir: './tests/E2E',
    timeout: 90_000,
    expect: { timeout: 10_000 },
    // one retry by default: the local threaded Apache occasionally serves a request without .env (BUG-231 → 500)
    retries: Number(process.env.E2E_RETRIES ?? 1),
    // the local Laragon server (threaded Apache, BUG-231) chokes on many parallel sign-ins; E2E_WORKERS overrides
    workers: Number(process.env.E2E_WORKERS ?? 2),
    reporter: [['list']],
    use: {
        // trailing slash required: tests use relative paths ('admin/login') under a sub-folder app URL
        baseURL: (process.env.E2E_BASE_URL ?? 'http://localhost/xlrm/public').replace(/\/?$/, '/'),
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    // owner rule 05-10: every interaction works alike in Chromium (Chrome / Edge), Firefox and WebKit (Safari)
    projects: [
        { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
        { name: 'firefox', use: { ...devices['Desktop Firefox'] } },
        { name: 'webkit', use: { ...devices['Desktop Safari'] } },
    ],
});
