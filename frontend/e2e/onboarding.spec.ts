import { expect, test } from '@playwright/test'
import { signIn, toast } from './helpers'

/**
 * Onboarding a new customer without code: organization → site → processes and activities
 * (imported from the industry library plus one added by hand) → project → study.
 */
test.setTimeout(120_000)

test('admin onboards a customer, defines processes and plans a study', async ({ page }) => {
  const n = Date.now().toString().slice(-5)
  const customer = `E2E Fine Chemicals ${n}`
  await signIn(page, 'demo-chemical', 'admin@demo-chemical.demo')

  // Customer
  await page.goto('/demo-chemical/organizations')
  await page.getByRole('button', { name: 'New organization' }).click()
  let d = page.getByRole('dialog')
  await d.getByLabel('Code', { exact: true }).fill(`EFC${n}`)
  await d.getByLabel('Name', { exact: true }).fill(customer)
  await d.getByRole('button', { name: 'Create organization' }).click()
  await page.getByRole('cell', { name: customer, exact: true }).click()

  // Site
  await page.getByRole('button', { name: 'Add top-level unit' }).first().click()
  d = page.getByRole('dialog')
  await d.getByLabel('Code', { exact: true }).fill(`S-${n}`)
  await d.getByLabel('Name', { exact: true }).fill('Dahej Site')
  await d.getByRole('button', { name: 'Add unit' }).click()
  await expect(page.getByRole('treeitem', { name: /Dahej Site/ })).toBeVisible()

  // Processes and activities
  await page.getByRole('link', { name: 'Process library' }).click()
  await page.waitForURL(/\/processes/)
  await page.getByRole('combobox', { name: 'Organization' }).selectOption({ label: customer })
  await expect(page.getByText('No processes yet')).toBeVisible()
  await page.getByRole('button', { name: 'Import from industry library' }).click()
  d = page.getByRole('dialog')
  await d.getByLabel('Industry library').selectOption({ label: 'Chemical manufacturing' })
  await d.getByRole('checkbox').nth(0).waitFor()
  await d.locator('label').filter({ hasText: 'Filter change' }).getByRole('checkbox').check()
  await d.getByRole('button', { name: /Import 1 selected/ }).click()
  await toast(page, /imported/)
  const tree = page.getByRole('tree', { name: 'Process library' })
  await expect(tree).toContainText('FLT-CHG-04')
  await expect(tree).toContainText('Fetch new filter cloth')

  await page.getByRole('button', { name: 'Actions for Filter change' }).click()
  await page.getByRole('menuitem', { name: 'Add under Filter change' }).click()
  d = page.getByRole('dialog')
  await d.getByLabel('Code', { exact: true }).fill('FLT-CHG-08')
  await d.getByLabel('Name', { exact: true }).fill('Return tools to the shadow board')
  await d.getByRole('button', { name: 'Add', exact: true }).click()
  await expect(tree).toContainText('Return tools to the shadow board')

  // Project and study on the new customer
  await page.getByRole('link', { name: 'Projects' }).click()
  await page.waitForURL(/\/projects$/)
  await page.getByRole('button', { name: 'New project' }).click()
  d = page.getByRole('dialog')
  await d.getByLabel('Organization').selectOption({ label: customer })
  await d.getByLabel('Code', { exact: true }).fill(`P-${n}`)
  await d.getByLabel('Name', { exact: true }).fill('Filtration turnaround')
  await d.getByRole('button', { name: 'Create project' }).click()
  await page.getByRole('button', { name: 'New study' }).click()
  await page.getByRole('button', { name: /^Motion Study/ }).click()
  await page.getByRole('button', { name: 'Continue' }).click()
  await page.getByLabel('Study code').fill(`MS-${n}`)
  await page.getByLabel('Study name').fill('Filter change motion study')
  await page.getByLabel('Where is it observed?').selectOption({ label: `S-${n} · Dahej Site` })
  const scope = page.getByLabel('Process scope')
  const value = await scope.locator('option', { hasText: 'FLT-CHG · Filter change' }).getAttribute('value')
  await scope.selectOption(value!)
  for (let i = 0; i < 3; i++) await page.getByRole('button', { name: 'Continue' }).click()
  await page.getByRole('button', { name: 'Create study' }).click()
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Filter change motion study')
  await expect(page.getByText('Motion Study').first()).toBeVisible()
})
