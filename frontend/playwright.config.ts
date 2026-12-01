import { defineConfig, devices } from '@playwright/test'

/**
 * End-to-end tests for critical workflows. They run against a real API seeded with the
 * synthetic demo workspaces (php artisan migrate:fresh --seed) and the Vite dev server.
 */
export default defineConfig({
  testDir: './e2e',
  timeout: 30_000,
  retries: process.env.CI ? 1 : 0,
  use: { baseURL: process.env.E2E_BASE_URL ?? 'http://127.0.0.1:5173', trace: 'retain-on-failure' },
  projects: [
    { name: 'desktop', use: { ...devices['Desktop Chrome'] } },
    { name: 'tablet', use: { ...devices['Galaxy Tab S4'] }, testMatch: /hierarchy/ },
  ],
  webServer: process.env.E2E_BASE_URL ? undefined : { command: 'npm run dev -- --port 5173 --strictPort', url: 'http://127.0.0.1:5173', reuseExistingServer: true },
})
