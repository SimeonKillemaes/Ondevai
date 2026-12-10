import { defineConfig, devices } from '@playwright/test';
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';

/**
 * End-to-end tests run the real app (php -S) against the Neon TEST branch,
 * never against dev or main. The test branch is reset before every run.
 */

// Read KEY=value lines from .env (same rules as src/Core/Env.php: real environment wins).
function loadDotEnv(): Record<string, string> {
  const values: Record<string, string> = {};
  if (!existsSync('.env')) return values;
  for (const line of readFileSync('.env', 'utf8').split(/\r?\n/)) {
    const match = line.match(/^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)\s*$/);
    if (match) values[match[1]] = match[2].replace(/^["']|["']$/g, '');
  }
  return values;
}

const env = { ...loadDotEnv(), ...process.env } as Record<string, string | undefined>;
const testDatabaseUrl = env.TEST_DATABASE_URL;
if (!testDatabaseUrl) {
  throw new Error('TEST_DATABASE_URL is not set. Add the Neon test branch URL to .env.');
}
if (testDatabaseUrl === env.DATABASE_URL) {
  throw new Error('TEST_DATABASE_URL must not be the same database as DATABASE_URL.');
}

export default defineConfig({
  testDir: './tests/e2e',
  globalSetup: './tests/e2e/global-setup.ts',
  // one browser at a time: all tests share the same test database
  workers: 1,
  fullyParallel: false,
  reporter: [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: 'http://localhost:8000',
    trace: 'retain-on-failure',
  },
  projects: [
    { name: 'desktop', use: { ...devices['Desktop Chrome'] } },
    { name: 'phone', use: { ...devices['Desktop Chrome'], viewport: { width: 360, height: 740 } } },
  ],
  webServer: {
    command: 'php -S localhost:8000 -t public',
    url: 'http://localhost:8000/health',
    // Fail instead of silently testing against a dev server that is already running on port 8000
    reuseExistingServer: false,
    timeout: 30_000,
    env: {
      DATABASE_URL: testDatabaseUrl,
      APP_ENV: 'test',
      GEOCODER: 'fake',
      // never the real Distill: the pretend one, with its guest page on this same server
      DISTILL_CLIENT: 'fake',
      // absolute: php -S runs from public/, and the fake's files must never be inside it
      DISTILL_FAKE_DIR: resolve('test-results/fake-distill'),
      APP_BASE_URL: 'http://localhost:8000',
    },
  },
});
