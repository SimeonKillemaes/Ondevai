import { defineConfig, devices } from '@playwright/test';

/**
 * Smoke test against a running site, e.g. the live Render URL:
 *   BASE_URL=https://<your-service>.onrender.com npx playwright test --config playwright.smoke.config.ts
 * (PowerShell: $env:BASE_URL="https://<your-service>.onrender.com"; npx playwright test --config playwright.smoke.config.ts)
 *
 * Unlike playwright.config.ts it starts no local server and resets no database: it only reads.
 */
const baseURL = process.env.BASE_URL;
if (!baseURL) {
  throw new Error('Set BASE_URL to the site to test, e.g. https://<your-service>.onrender.com');
}

export default defineConfig({
  testDir: './tests/e2e',
  testMatch: 'smoke.spec.ts',
  workers: 1,
  retries: 1, // one retry: a cold start can make the very first request slow
  reporter: [['list']],
  use: {
    baseURL,
    trace: 'retain-on-failure',
  },
  projects: [
    { name: 'desktop', use: { ...devices['Desktop Chrome'] } },
    { name: 'phone', use: { ...devices['Desktop Chrome'], viewport: { width: 360, height: 740 } } },
  ],
});
