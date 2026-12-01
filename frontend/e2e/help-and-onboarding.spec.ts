import { expect, test } from '@playwright/test'
import { signIn } from './helpers'

test('help opens the guide for the page and switches between guides', async ({ page }) => {
  await signIn(page, 'demo-paper', 'observer@demo-paper.demo')
  await page.getByRole('button', { name: 'Help' }).click()
  const help = page.getByRole('dialog', { name: 'Help' })
  await expect(help.getByRole('tab', { name: 'Capturing observations' })).toHaveAttribute('aria-selected', 'true')
  await expect(help.getByRole('tabpanel')).toContainText('No network?')
  await help.getByRole('tab', { name: 'Reviewing results' }).click()
  await expect(help.getByRole('tabpanel')).toContainText('Estimated opportunities are estimates')
  await page.keyboard.press('Escape')
  await expect(help).toBeHidden()
})

test('administrators see what is left to set up, and can hide it', async ({ page }) => {
  await signIn(page, 'demo-pharma', 'admin@demo-pharma.demo')
  const card = page.getByRole('heading', { name: 'Getting started' }).locator('xpath=ancestor::*[contains(@class,"rounded")][1]')
  await expect(page.getByRole('progressbar', { name: 'Set-up progress' })).toBeVisible()
  await expect(card).toContainText(/\d of 9 done/)
  await expect(page.getByRole('link', { name: /Apply your industry template/ }).getByLabel('Done')).toBeVisible()
  await page.getByRole('button', { name: 'Hide getting started' }).click()
  await page.reload()
  await expect(page.getByRole('heading', { name: 'Good to see you', exact: false })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Getting started' })).toBeHidden()

  // Not for people who do not administer the workspace.
  await page.getByRole('button', { name: 'Account menu' }).click()
  await page.getByRole('menuitem', { name: 'Sign out' }).click()
  await signIn(page, 'demo-pharma', 'consultant@demo-pharma.demo')
  await expect(page.getByRole('heading', { name: 'Good to see you', exact: false })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Getting started' })).toBeHidden()
})
