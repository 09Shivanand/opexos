import { expect, test } from '@playwright/test'
import { signIn } from './helpers'

test('an admin maps a new unit into the paper mill hierarchy', async ({ page }) => {
  const code = `E2E-${Date.now().toString().slice(-6)}`
  await signIn(page, 'demo-paper', 'admin@demo-paper.demo')

  await page.goto('/demo-paper/organizations')
  await page.getByRole('cell', { name: 'Demo Paper & Pulp Corporation', exact: true }).click()
  await expect(page.getByRole('tree', { name: 'Organization hierarchy' })).toContainText('Paper Machine 1')

  await page.getByRole('button', { name: 'Add under Paper Machine 1' }).click()
  const dialog = page.getByRole('dialog')
  // Only "Machine Section" may sit under a Machine in this workspace's configuration.
  await expect(dialog.getByLabel('Level', { exact: true }).locator('option')).toHaveText(['Machine Section'])
  await dialog.getByLabel('Code', { exact: true }).fill(code)
  await dialog.getByLabel('Name', { exact: true }).fill('Winder Section')
  await dialog.getByRole('button', { name: 'Add unit' }).click()

  await expect(page.getByRole('status').filter({ hasText: 'Winder Section added' })).toBeVisible()
  await expect(page.getByRole('treeitem', { name: /Winder Section/ })).toBeVisible()

  // Clean up so the test is repeatable.
  await page.getByRole('button', { name: 'Actions for Winder Section' }).click()
  await page.getByRole('menuitem', { name: 'Delete' }).click()
  await page.getByRole('button', { name: 'Delete unit' }).click()
  await expect(page.getByRole('treeitem', { name: /Winder Section/ })).toHaveCount(0)
})
