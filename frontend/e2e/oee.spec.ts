import { expect, test, type Page } from '@playwright/test'
import { signIn, signOut, toast } from './helpers'

test.setTimeout(90_000)

async function openStudy(page: Page, code: string) {
  await page.goto('/demo-auto/studies')
  await page.getByPlaceholder('Search studies').fill(code)
  await page.getByRole('cell', { name: code, exact: true }).click()
  await expect(page.getByRole('tab', { name: 'Overview' })).toBeVisible()
}

async function move(page: Page, label: string) {
  await page.getByRole('button', { name: 'Move study' }).click()
  await page.getByRole('menuitem', { name: label }).click()
  await page.getByRole('dialog').getByRole('button', { name: label }).click()
  await toast(page, 'Study status changed')
}

test('OEE: losses, stop reasons and per-line results', async ({ page }) => {
  await signIn(page, 'demo-auto', 'consultant@demo-auto.demo')
  await openStudy(page, 'OEE-PRS-01')
  await page.getByRole('tab', { name: 'Analysis' }).click()
  await page.getByRole('tab', { name: 'OEE', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Where the time goes — the six big losses' })).toBeVisible()
  await expect(page.getByRole('list', { name: 'Loss waterfall' })).toContainText('Fully productive time')
  await expect(page.getByRole('list', { name: 'Stop time by reason' })).toContainText('Jam or blockage')
  await expect(page.getByRole('table', { name: 'OEE per equipment' })).toContainText('PL-2')
  await expect(page.getByRole('img', { name: /State timeline of PL-1/ })).toBeVisible()
})

test('OEE capture: states with a stop reason survive a reload, counts upload', async ({ page }) => {
  await signIn(page, 'demo-auto', 'consultant@demo-auto.demo')
  await openStudy(page, 'OEE-PRS-01')
  await move(page, 'Reopen capture')
  await signOut(page)

  await signIn(page, 'demo-auto', 'observer@demo-auto.demo')
  await openStudy(page, 'OEE-PRS-01')
  await page.getByRole('button', { name: 'Capture' }).click()
  await page.getByLabel('Equipment', { exact: true }).selectOption({ label: 'PL-2 · Press line 2 (mechanical, 5 stations)' })
  await page.getByRole('button', { name: /Running/ }).click()
  await page.waitForTimeout(1200)
  await page.getByRole('button', { name: /Breakdown/ }).click()
  await page.getByRole('button', { name: 'Electrical or control failure' }).click()
  await expect(page.getByRole('button', { name: 'Electrical or control failure' })).toHaveAttribute('aria-pressed', 'true')

  // The running state lives on the device: a reload keeps it.
  await page.reload()
  await expect(page.getByText(/Breakdown since/)).toBeVisible()
  await expect(page.getByRole('button', { name: /Breakdown/ })).toHaveAttribute('aria-pressed', 'true')
  await page.getByRole('button', { name: 'End observation' }).click()

  await page.getByLabel('Good').fill('180')
  await page.getByLabel('Rejected').fill('4')
  await page.getByLabel('Unit').fill('panels')
  await page.getByRole('button', { name: 'Record count' }).click()
  await expect(page.getByRole('status').filter({ hasText: '180 good and 4 rejected panels recorded' })).toBeVisible()
  await expect(page.getByText('3 uploaded this session')).toBeVisible({ timeout: 20_000 })

  await page.goto('/demo-auto')
  await signOut(page)
  await signIn(page, 'demo-auto', 'consultant@demo-auto.demo')
  await openStudy(page, 'OEE-PRS-01')
  await move(page, 'Close data collection')
  await move(page, 'Start analysis')
})
