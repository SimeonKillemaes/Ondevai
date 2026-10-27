import { execFileSync } from 'node:child_process';

/** Rebuild the test branch (schema + seed) before the end-to-end tests run. */
export default function globalSetup(): void {
  execFileSync('php', ['bin/db.php', 'reset', '--test'], {
    stdio: 'inherit',
    // db.php only runs when APP_ENV is local or test
    env: { ...process.env, APP_ENV: 'test' },
  });
}
