import { defineConfig, devices } from '@playwright/test';

const localCandidateURL = 'http://127.0.0.1:8080';
const baseURL = process.env.BASE_URL || localCandidateURL;

if (process.env.CI) {
  const { hostname } = new URL(baseURL);
  if (!['127.0.0.1', 'localhost', '::1'].includes(hostname)) {
    throw new Error('CI Playwright must target the checkout served locally, never a production site.');
  }
}

export default defineConfig({
  testDir: './tests/e2e',
  timeout: 60000,
  expect: {
    timeout: 10000
  },
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 1,
  workers: 1,
  reporter: 'list',
  use: {
    baseURL,
    navigationTimeout: 45000,
    actionTimeout: 15000,
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
  },
  webServer: {
    command: 'php -S 127.0.0.1:8080 -t .',
    url: `${localCandidateURL}/api/health.php`,
    reuseExistingServer: !process.env.CI,
    timeout: 60000,
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
    {
      name: 'Mobile Chrome',
      use: { ...devices['Pixel 5'] },
    },
  ],
});
