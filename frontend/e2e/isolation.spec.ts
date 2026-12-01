import { expect, test } from '@playwright/test'
import { signIn } from './helpers'

test('each workspace sees only its own organizations and vocabulary', async ({ page }) => {
  await signIn(page, 'demo-auto', 'admin@demo-auto.demo')
  await page.goto('/demo-auto/organizations')
  await expect(page.getByRole('table', { name: 'Organizations' })).toContainText('Demo Automotive Manufacturing')
  await expect(page.getByRole('table', { name: 'Organizations' })).not.toContainText('Paper')

  await page.getByRole('cell', { name: 'Demo Automotive Manufacturing', exact: true }).click()
  await expect(page.getByLabel('Levels in use')).toHaveText('Plant›Shop›Line›Station')
})

test('a customer viewer cannot change the hierarchy', async ({ page }) => {
  await signIn(page, 'demo-chemical', 'viewer@demo-chemical.demo')
  await page.goto('/demo-chemical/organizations')
  await expect(page.getByRole('button', { name: 'New organization' })).toHaveCount(0)
  await page.getByRole('cell', { name: 'Demo Chemical Industries', exact: true }).click()
  await expect(page.getByRole('tree')).toContainText('Filtration')
  await expect(page.getByRole('button', { name: /Add under/ })).toHaveCount(0)
  await expect(page.getByRole('link', { name: 'Users' })).toHaveCount(0)
})

test('signing out returns to the sign-in page and protects routes', async ({ page }) => {
  await signIn(page, 'demo-pharma', 'admin@demo-pharma.demo')
  await page.getByRole('button', { name: 'Account menu' }).click()
  await page.getByRole('menuitem', { name: 'Sign out' }).click()
  await page.waitForURL('/demo-pharma/login')
  await page.goto('/demo-pharma/settings/users')
  await expect(page).toHaveURL(/\/demo-pharma\/login/)
})

test('a workspace address belongs to its workspace', async ({ page }) => {
  await signIn(page, 'demo-pharma', 'admin@demo-pharma.demo')
  await page.goto('/demo-paper/studies')
  await expect(page.getByText('You are signed in to Demo Pharma Manufacturing')).toBeVisible()
  await expect(page.getByRole('table')).toHaveCount(0)
})
