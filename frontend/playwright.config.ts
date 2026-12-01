import { defineConfig, devices } from '@playwright/test'

/**
 * End-to-end tests against the real backend (no API mocks).
 * The backend must have been migrated and seeded with the local sample data:
 *   cd ../backend && php artisan migrate --seed   (APP_ENV=local)
 * In CI the workflow starts both servers; locally existing servers are reused.
 */
export default defineConfig({
  testDir: './e2e',
  timeout: 120_000,
  expect: { timeout: 15_000 },
  retries: process.env.CI ? 1 : 0,
  workers: 1,
  reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : 'list',
  use: {
    baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:5173',
    trace: 'retain-on-failure',
    // Fail fast instead of hanging until the test timeout when an element never becomes actionable.
    actionTimeout: 20_000,
  },
  projects: [
    { name: 'mobile-chrome', use: { ...devices['Pixel 7'] } },
    { name: 'desktop-chrome', use: { ...devices['Desktop Chrome'] } },
  ],
  webServer: [
    {
      command: 'php artisan serve --port=8000',
      cwd: '../backend',
      url: 'http://localhost:8000/up',
      reuseExistingServer: true,
      timeout: 60_000,
    },
    {
      command: 'npm run dev',
      url: 'http://localhost:5173',
      reuseExistingServer: true,
      timeout: 60_000,
    },
  ],
})
