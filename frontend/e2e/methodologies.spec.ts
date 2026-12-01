import { expect, test, type Page } from '@playwright/test'
import { signIn } from './helpers'

async function openAnalysis(page: Page, ws: string, code: string) {
  await page.goto(`/${ws}/studies`)
  await page.getByPlaceholder('Search studies').fill(code)
  await page.getByRole('cell', { name: code, exact: true }).click()
  await page.getByRole('tab', { name: 'Analysis' }).click()
}

test('SMED: the plan is previewed, saved and recomputed', async ({ page }) => {
  await signIn(page, 'demo-pharma', 'consultant@demo-pharma.demo')
  await openAnalysis(page, 'demo-pharma', 'SMED-CMP-01')
  await page.getByRole('tab', { name: 'Changeover' }).click()
  const table = page.getByRole('table', { name: 'SMED plan per element' })
  await expect(table).toContainText('Collect change parts')
  await expect(page.getByText('Changeovers timed')).toBeVisible()

  // Try shortening the QA release: the headline figure changes before anything is saved.
  const machineStopped = page.getByText('With the plan', { exact: true }).first().locator('..')
  const before = await machineStopped.innerText()
  await page.getByLabel('Plan: CMP-SET-06 · QA release to run').selectOption('reduce')
  await expect(page.getByRole('button', { name: 'Save plan' })).toBeDisabled()
  await page.getByLabel('Reduction % for CMP-SET-06 · QA release to run').fill('20')
  await expect(page.getByText('Preview of the plan below — not saved yet.')).toBeVisible()
  await expect(machineStopped).not.toHaveText(before)

  await page.getByRole('button', { name: 'Save plan' }).click()
  await expect(page.getByText('SMED plan saved')).toBeVisible()
  await expect(page.getByText('Today versus the saved plan.')).toBeVisible()
  await expect(page.getByLabel('Plan: CMP-SET-06 · QA release to run')).toHaveValue('reduce')

  // Put it back so the demo stays as seeded.
  await page.getByLabel('Plan: CMP-SET-06 · QA release to run').selectOption('keep')
  await page.getByRole('button', { name: 'Save plan' }).click()
  await expect(page.getByText('SMED plan saved')).toHaveCount(2)
})

test('line balancing: yamazumi against takt, proposal and station assignment', async ({ page }) => {
  await signIn(page, 'demo-auto', 'consultant@demo-auto.demo')
  await openAnalysis(page, 'demo-auto', 'LB-T1-01')
  await page.getByRole('tab', { name: 'Line balance' }).click()
  await expect(page.getByRole('img', { name: /^Station loads\. Takt 1 min 00 s\. ST05 .*over takt/ })).toBeVisible()
  await expect(page.getByRole('img', { name: /^Proposed station loads/ })).toBeVisible()
  await expect(page.getByRole('table', { name: 'Tasks and their station' })).toContainText('Route harness')

  // Moving a task previews the new loads; nothing is saved until asked.
  await page.getByLabel('Station for T1-06-01 · Pick harness from kit').selectOption('ST05')
  await expect(page.getByRole('heading', { name: 'Station loads (preview)' })).toBeVisible()
  await page.getByLabel('Station for T1-06-01 · Pick harness from kit').selectOption('ST06')
  await expect(page.getByRole('heading', { name: 'Station loads today' })).toBeVisible()

  // Adopting the proposal fills the layout with three stations.
  await page.getByRole('button', { name: 'Use as layout' }).click()
  await expect(page.getByLabel('Station 3 code')).toHaveValue('S03')
  await expect(page.getByRole('button', { name: 'Save layout' })).toBeEnabled()
})
