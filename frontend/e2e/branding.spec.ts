import { expect, test } from '@playwright/test'
import { signIn } from './helpers'

// A 24×8 navy PNG.
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAABgAAAAICAIAAABsw6g0AAAAFElEQVR4nGOQs8qjCmIYNWgkGwQAMi+UgYu1XOQAAAAASUVORK5CYII=', 'base64')

test('tenant admin brands reports with a readable colour, footer and logo', async ({ page }) => {
  await signIn(page, 'demo-auto', 'admin@demo-auto.demo')
  await page.getByRole('link', { name: 'Branding' }).click()
  await expect(page.getByRole('heading', { name: 'Branding', level: 1 })).toBeVisible()
  const preview = page.getByLabel('Preview of a report cover')

  // Too light for white header text: explained before saving, refused by the server.
  const colour = page.getByLabel('Brand colour', { exact: true })
  await colour.fill('#FFD966')
  await expect(page.getByText(/too light, needs at least 4\.5:1/)).toBeVisible()
  await page.getByRole('button', { name: 'Save branding' }).click()
  await expect(page.getByRole('alert').filter({ hasText: /contrast of .*choose a darker colour/ })).toBeVisible()

  await colour.fill('#7A1F3D')
  await page.getByLabel('Footer text').fill('Trim Line 1 improvement programme')
  await expect(preview).toContainText('Trim Line 1 improvement programme')
  await page.getByRole('button', { name: 'Save branding' }).click()
  await expect(page.getByRole('status').filter({ hasText: 'Branding saved.' }).first()).toBeVisible({ timeout: 15_000 })

  await page.getByLabel('Logo file').setInputFiles({ name: 'logo.png', mimeType: 'image/png', buffer: PNG })
  // The upload is scanned and stored before the logo is served: allow for a busy server.
  await expect(page.getByRole('img', { name: 'Current logo' })).toBeVisible({ timeout: 15_000 })
  await page.reload()
  await expect(page.getByLabel('Brand colour', { exact: true })).toHaveValue('#7A1F3D')
  await expect(page.getByRole('img', { name: 'Current logo' })).toBeVisible()
})
