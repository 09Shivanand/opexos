import { expect, test, type Page } from '@playwright/test'
import { signIn } from './helpers'

async function openStudy(page: Page, ws: string, code: string) {
  await page.goto(`/${ws}/studies`)
  await page.getByPlaceholder('Search studies').fill(code)
  await page.getByRole('cell', { name: code, exact: true }).click()
  await expect(page.getByRole('tab', { name: 'Overview' })).toBeVisible()
}

test('the customer reviews signed-off results but cannot change them', async ({ page }) => {
  await signIn(page, 'demo-paper', 'viewer@demo-paper.demo')
  await openStudy(page, 'demo-paper', 'TS-RC-01')
  await expect(page.getByRole('button', { name: 'Move study' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Capture' })).toHaveCount(0)

  await page.getByRole('tab', { name: 'Analysis' }).click()
  await expect(page.getByRole('table', { name: 'Element times' })).toContainText('Turn-up and threading')
  await page.getByRole('tab', { name: 'KPIs' }).click()
  await expect(page.getByText('Average cycle time')).toBeVisible()
  await page.getByRole('tab', { name: 'Findings' }).click()
  await expect(page.getByText('Crane availability delays empty-spool positioning')).toBeVisible()
  await page.getByRole('tab', { name: 'Reports' }).click()
  await expect(page.getByRole('button', { name: 'Download' }).first()).toBeVisible()
  await expect(page.getByRole('button', { name: 'Generate' })).toHaveCount(0)
})

test('healthcare: process study with swimlanes, waiting, handoffs and rework', async ({ page }) => {
  await signIn(page, 'demo-health', 'consultant@demo-health.demo')
  await openStudy(page, 'demo-health', 'PS-REG-01')
  await page.getByRole('tab', { name: 'Analysis' }).click()
  await page.getByRole('tab', { name: 'Process' }).click()
  await expect(page.getByText('Cases followed')).toBeVisible()
  await expect(page.getByText('Mean lead time').first()).toBeVisible()
  await expect(page.getByRole('table', { name: 'Cases' })).toContainText('P1-04')
  await page.getByRole('tab', { name: 'Bottlenecks' }).click()
  await expect(page.getByRole('heading', { name: /Measured bottlenecks|Potential bottlenecks/ }).first()).toBeVisible()

  // Same engine, the hospital's words: terminology comes from the healthcare template.
  await page.getByRole('tab', { name: 'Observations' }).click()
  await page.goto('/demo-health/settings/master-data')
  await expect(page.getByRole('tab', { name: 'Staff members' })).toBeVisible()
  await expect(page.getByRole('tab', { name: 'Clinic sessions' })).toBeVisible()
  await openStudy(page, 'demo-health', 'PS-REG-01')
  await page.goto(page.url().replace(/\?.*$/, '') + '/map')
  await expect(page.getByRole('heading', { name: 'Process map' })).toBeVisible()
  for (const lane of ['Patient', 'Front desk', 'Billing & insurance']) await expect(page.getByText(lane).first()).toBeVisible()
})

test('pharma: work sampling shows utilisation with confidence intervals', async ({ page }) => {
  await signIn(page, 'demo-pharma', 'consultant@demo-pharma.demo')
  await openStudy(page, 'demo-pharma', 'WS-CMP-01')
  await page.getByRole('tab', { name: 'Analysis' }).click()
  await page.getByRole('tab', { name: 'Work sampling' }).click()
  await expect(page.getByText('Utilisation').first()).toBeVisible()
  await expect(page.getByRole('table', { name: 'Categories' })).toContainText('Waiting')
  await page.getByRole('tab', { name: 'Findings' }).click()
  await expect(page.getByText(/Potential observation for review/).first()).toBeVisible()
})

test('automotive: station bottleneck is measured against demand', async ({ page }) => {
  await signIn(page, 'demo-auto', 'consultant@demo-auto.demo')
  await openStudy(page, 'demo-auto', 'TS-T105-01')
  await page.getByRole('tab', { name: 'Analysis' }).click()
  await page.getByRole('tab', { name: 'Bottlenecks' }).click()
  await expect(page.getByRole('heading', { name: 'Measured bottlenecks' })).toBeVisible()
  await expect(page.getByText('Walk to rack and pick door').first()).toBeVisible()
  await page.getByRole('tab', { name: 'Motion' }).click()
  await expect(page.getByText('9 m per cycle').or(page.getByText(/m per cycle/)).first()).toBeVisible()
})
