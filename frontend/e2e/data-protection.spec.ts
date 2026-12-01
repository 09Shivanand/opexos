import { expect, test } from '@playwright/test'
import { signIn } from './helpers'

/** Tenant admin: retention bounds and a workspace export, through the UI. */
test('tenant admin sets retention and exports the workspace', async ({ page }) => {
  test.setTimeout(120_000)
  await signIn(page, 'demo-health', 'admin@demo-health.demo')
  await page.getByRole('link', { name: 'Security & data' }).click()
  await expect(page.getByRole('heading', { name: 'Security & data', level: 1 })).toBeVisible()

  const audit = page.getByLabel('Audit log (days)')
  await audit.fill('100')
  await page.getByRole('button', { name: 'Save retention' }).click()
  // The reason appears under the field itself.
  await expect(page.getByRole('alert').filter({ hasText: 'The audit log field must be at least 365.' })).toBeVisible()
  await expect(audit).toHaveAttribute('aria-invalid', 'true')
  await audit.fill('1095')
  await page.getByRole('button', { name: 'Save retention' }).click()
  await expect(page.getByRole('status').filter({ hasText: 'Retention settings saved.' }).first()).toBeVisible()

  await page.getByRole('button', { name: 'Prepare export' }).click()
  const exports = page.getByRole('table', { name: 'Workspace exports' })
  const newest = exports.getByRole('row').nth(1)   // newest first, under the header row
  await expect(newest).toContainText('Ready', { timeout: 60_000 })
  await expect(newest).toContainText(/records in \d+ tables/)
  const popup = page.waitForEvent('popup')
  await newest.getByRole('button', { name: 'Download' }).click()
  await popup
})

/** Platform administrator: deletion needs the typed address and a reason, closes the workspace at once, and can be cancelled. */
test('platform administrator schedules and cancels a workspace deletion', async ({ page }) => {
  test.setTimeout(120_000)
  const n = Date.now().toString().slice(-6)
  const slug = `e2e-del-${n}`
  const name = `E2E Deletion ${n}`
  await page.goto('/login')
  await page.getByRole('button', { name: 'Platform administrator sign-in' }).click()
  await page.getByLabel('Email').fill('platform@opexos.demo')
  await page.getByLabel('Password').fill(process.env.DEMO_PASSWORD ?? 'OpExOS-Demo-2026')
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  await page.waitForURL('/platform/tenants')

  await page.getByRole('button', { name: 'Provision workspace' }).click()
  let d = page.getByRole('dialog')
  await d.getByLabel('Organization name').fill(name)
  await d.getByLabel('Workspace address').fill(slug)
  await d.getByLabel('Name', { exact: true }).fill('E2E Admin')
  await d.getByLabel('Email', { exact: true }).fill(`admin@${slug}.test`)
  await d.getByLabel('Temporary password').fill('Deletion-Test-2026')
  await d.getByRole('button', { name: 'Provision workspace' }).click()
  await expect(d).toBeHidden()

  await page.getByPlaceholder('Search workspaces').fill(slug)
  await page.getByRole('button', { name: `Actions for ${name}` }).click()
  await page.getByRole('menuitem', { name: 'Delete workspace…' }).click()
  d = page.getByRole('dialog')
  const schedule = d.getByRole('button', { name: 'Schedule deletion' })
  await d.getByLabel('Reason').fill('End-to-end test workspace')
  await d.getByLabel(`Type ${slug} to confirm`).fill(`${slug}-x`)
  await expect(schedule).toBeDisabled()
  await d.getByLabel(`Type ${slug} to confirm`).fill(slug)
  await schedule.click()
  await expect(d).toBeHidden()
  const row = page.getByRole('table', { name: 'Workspaces', exact: true }).getByRole('row').filter({ hasText: slug })
  await expect(row).toContainText('Deletion scheduled')
  await expect(row).toContainText('Deleted for good after')
  await expect(page.getByRole('table', { name: 'Workspace deletion requests' })).toContainText('End-to-end test workspace')

  await page.getByRole('button', { name: `Actions for ${name}` }).click()
  await page.getByRole('menuitem', { name: 'Cancel deletion' }).click()
  await expect(row).toContainText('Suspended')
})
