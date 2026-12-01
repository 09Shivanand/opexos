import { expect, test, type Locator, type Page } from '@playwright/test'
import { signIn, signOut, toast } from './helpers'

/**
 * Phase 1 Definition of Done, through the UI with three people of one workspace:
 * the project manager plans, the observer captures, the consultant analyses and writes the
 * finding, the project manager reviews and approves, and a report is generated.
 */
test.describe.configure({ mode: 'serial' })
test.setTimeout(180_000)

const WS = 'demo-paper'
const stamp = Date.now().toString().slice(-5)
const PROJECT = `E2E-${stamp}`
const STUDY = `TS-E2E-${stamp}`

async function openStudy(page: Page) {
  await page.goto(`/${WS}/studies`)
  await page.getByPlaceholder('Search studies').fill(STUDY)
  await page.getByRole('cell', { name: STUDY, exact: true }).click()
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Reel change E2E')
}

/** Select the option whose text contains `text` (option labels carry codes and indentation). */
async function pick(select: Locator, text: string) {
  // Options arrive with the API response: wait for them rather than read them once.
  let value: string | null = null
  await expect.poll(async () => {
    value = await select.evaluate((el, t) => Array.from((el as unknown as { options: ArrayLike<{ text: string; value: string }> }).options).find((o) => o.text.includes(t))?.value ?? null, text)
    return value
  }, { message: `option containing “${text}”`, timeout: 15_000 }).not.toBeNull()
  await select.selectOption(value!)
}

async function move(page: Page, label: string) {
  await page.getByRole('button', { name: 'Move study' }).click()
  await page.getByRole('menuitem', { name: label }).click()
  await page.getByRole('dialog').getByRole('button', { name: label }).click()
  await toast(page, 'Study status changed')
}

test('project manager plans a project and a time study', async ({ page }) => {
  await signIn(page, WS, 'pm@demo-paper.demo')
  await page.getByRole('link', { name: 'Projects' }).click()
  await page.getByRole('button', { name: 'New project' }).click()
  const d = page.getByRole('dialog')
  await d.getByLabel('Organization').selectOption({ label: 'Demo Paper & Pulp Corporation' })
  await d.getByLabel('Code', { exact: true }).fill(PROJECT)
  await d.getByLabel('Name', { exact: true }).fill('E2E reel change programme')
  await d.getByRole('button', { name: 'Create project' }).click()
  await expect(page.getByRole('heading', { level: 1 })).toContainText('E2E reel change programme')

  await page.getByRole('button', { name: 'New study' }).click()
  // Methodology registry: live methodologies are selectable, planned ones are not.
  await expect(page.getByRole('button', { name: /Value Stream Mapping/ })).toBeDisabled()
  await page.getByRole('button', { name: /^Time Study/ }).click()
  await page.getByRole('button', { name: 'Continue' }).click()
  await page.getByLabel('Study code').fill(STUDY)
  await page.getByLabel('Study name').fill('Reel change E2E')
  await pick(page.getByLabel('Where is it observed?'), 'Reel Handling')
  await pick(page.getByLabel('Process scope'), 'RC · Reel change')
  await page.getByLabel('Planned observations').fill('12')
  await page.getByRole('button', { name: 'Continue' }).click()
  await page.getByLabel('Performance rating').selectOption('study_level')
  await page.getByLabel('Study rating (%)').fill('105')
  await page.getByRole('button', { name: 'Continue' }).click()
  await page.getByRole('button', { name: 'Add person' }).click()
  await pick(page.getByLabel('Person').last(), 'Kavya Iyer')
  await page.getByLabel('Role').last().selectOption('observer')
  await page.getByRole('button', { name: 'Add person' }).click()
  await pick(page.getByLabel('Person').last(), 'Arjun Mehta')
  await page.getByLabel('Role').last().selectOption('analyst')
  await page.getByRole('button', { name: 'Continue' }).click()
  await page.getByRole('button', { name: 'Create study' }).click()

  await expect(page.getByRole('heading', { level: 1 })).toContainText('Reel change E2E')
  await expect(page.getByLabel('Study lifecycle')).toBeVisible()
  await move(page, 'Mark as planned')
  await move(page, 'Start data collection')
  await expect(page.getByRole('heading', { level: 1 })).toContainText('In progress')
})

test('observer captures cycles on the capture screen', async ({ page }) => {
  await signIn(page, WS, 'observer@demo-paper.demo')
  await openStudy(page)
  await page.getByRole('button', { name: 'Capture' }).click()
  await expect(page.getByRole('heading', { name: 'Reel change E2E' })).toBeVisible()
  await page.getByLabel('Operator').selectOption({ index: 1 })
  const elements = page.getByRole('region', { name: 'Elements' }).getByRole('button', { pressed: false })
  for (let cycle = 0; cycle < 3; cycle++) {
    for (const name of ['Prepare empty spool', 'Crane empty spool to reel', 'Turn-up and threading']) {
      await elements.filter({ hasText: name }).first().click()
      await page.waitForTimeout(350)
    }
  }
  await page.getByRole('button', { name: 'Stop' }).click()
  await expect(page.getByText('0 waiting to upload')).toBeVisible({ timeout: 20_000 })
  await expect(page.getByText('9 uploaded this session')).toBeVisible()
})

test('capture works from the keyboard alone', async ({ page }) => {
  await signIn(page, WS, 'observer@demo-paper.demo')
  await openStudy(page)
  await page.getByRole('button', { name: 'Capture' }).click()
  const region = page.getByRole('region', { name: 'Elements' })
  await expect(region).toBeVisible()
  const stop = page.getByRole('button', { name: 'Stop' })

  // Tab reaches the element buttons; Enter starts timing.
  let guard = 0
  while (!(await page.evaluate(() => document.activeElement?.hasAttribute('data-capture-key') ?? false)) && guard++ < 40) {
    await page.keyboard.press('Tab')
  }
  expect(guard).toBeLessThan(40)
  await page.keyboard.press('Enter')
  await expect(region.getByRole('button', { pressed: true })).toHaveCount(1)

  // Space on another control keeps its own meaning: the timer keeps running.
  const lower = page.getByRole('button', { name: 'Lower rating' })
  if (await lower.count()) {
    await lower.focus()
    await page.keyboard.press(' ')
    await expect(stop).toBeEnabled()
  }
  // Esc discards the running element.
  await page.keyboard.press('Escape')
  await expect(stop).toBeDisabled()

  // Number keys tap elements; space stops and records.
  await page.locator('body').focus()
  for (const key of ['1', '2', '3']) {
    await page.keyboard.press(key)
    await page.waitForTimeout(300)
  }
  await page.keyboard.press(' ')
  await expect(stop).toBeDisabled()
  await expect(page.getByText('3 uploaded this session')).toBeVisible({ timeout: 20_000 })
})

test('analysis, finding with evidence, review, recommendation, action and report', async ({ page }) => {
  // Consultant closes collection, checks the analysis and writes the finding.
  await signIn(page, WS, 'consultant@demo-paper.demo')
  await openStudy(page)
  await move(page, 'Close data collection')
  await move(page, 'Start analysis')
  await page.getByRole('tab', { name: 'Analysis' }).click()
  await expect(page.getByRole('table', { name: 'Element times' })).toContainText('RC-01')
  await expect(page.getByText(/one study rating of 105 %/)).toBeVisible()

  await page.getByRole('tab', { name: 'Findings' }).click()
  await page.getByRole('button', { name: 'New finding' }).click()
  const d = page.getByRole('dialog')
  await d.getByLabel('Title').fill('Turn-up dominates the E2E reel change')
  await d.getByLabel('What did you observe?').fill('Turn-up and threading takes the largest share of the cycle in every observed reel change.')
  await pick(d.getByLabel('Key evidence'), 'Mean time — RC-03')
  await d.getByRole('button', { name: 'Create finding' }).click()
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Turn-up dominates')
  await expect(page.getByText('time:elements[RC-03].stats.mean_s')).toBeVisible()
  await page.getByRole('button', { name: 'Submit for review' }).click()
  await expect(page.getByText('In review').first()).toBeVisible()
  const findingUrl = page.url()
  await signOut(page)

  // Project manager reviews: the author cannot approve their own finding.
  await signIn(page, WS, 'pm@demo-paper.demo')
  await page.goto(findingUrl)
  await page.getByRole('button', { name: 'Approve' }).click()
  await expect(page.getByText('Approved').first()).toBeVisible()
  await signOut(page)

  // Consultant recommends.
  await signIn(page, WS, 'consultant@demo-paper.demo')
  await page.goto(findingUrl)
  await page.getByRole('button', { name: 'Add', exact: true }).click()
  const r = page.getByRole('dialog')
  await r.getByLabel('Recommendation').fill('Pre-thread the tail before turn-up')
  await r.getByLabel('Why it addresses the finding').fill('Preparing the tail during the previous reel removes most of the threading time.')
  await r.getByRole('button', { name: 'Add recommendation' }).click()
  await expect(page.getByText('Accepted — awaiting approval')).toBeVisible()
  await signOut(page)

  // Project manager approves the recommendation, assigns an action and reports.
  await signIn(page, WS, 'pm@demo-paper.demo')
  await page.goto(findingUrl)
  const rec = page.locator('article').filter({ hasText: 'Pre-thread the tail' })
  await rec.getByRole('button', { name: 'Approve' }).click()
  await expect(rec.getByText('Approved', { exact: true })).toBeVisible()
  await rec.getByRole('button', { name: 'Action' }).click()
  const a = page.getByRole('dialog')
  await a.getByLabel('Action', { exact: true }).fill('Train both crews on tail pre-threading')
  await pick(a.getByLabel('Owner', { exact: true }), 'Rahul Desai')
  await a.getByLabel('Due').fill('2026-12-15')
  await a.getByRole('button', { name: 'Create action' }).click()
  await expect(rec.getByText('Train both crews on tail pre-threading')).toBeVisible()

  await page.getByRole('link', { name: 'Actions' }).click()
  await expect(page.getByRole('listitem', { name: 'Open' })).toContainText('Train both crews on tail pre-threading')

  await openStudy(page)
  await move(page, 'Send for review')
  await page.getByRole('tab', { name: 'Reports' }).click()
  await page.getByRole('button', { name: 'Generate' }).click()
  await expect(page.getByRole('table', { name: 'Report runs' }).getByText('Done').first()).toBeVisible({ timeout: 60_000 })
  await expect(page.getByRole('button', { name: 'Download' }).first()).toBeVisible()
})
