import AxeBuilder from '@axe-core/playwright'
import { expect, test, type Page } from '@playwright/test'
import { appendFileSync } from 'node:fs'
import { signIn } from './helpers'

/**
 * Hardening §12.5: automated WCAG 2.1 AA checks (axe) on the main routes, in both themes.
 * Serious and critical violations fail the test; the full list is attached to the report.
 */
test.setTimeout(240_000)

async function studyUrl(page: Page, ws: string, code: string) {
  await page.goto(`/${ws}/studies`)
  await page.getByPlaceholder('Search studies').fill(code)
  await page.getByRole('cell', { name: code, exact: true }).click()
  await page.getByRole('tab', { name: 'Overview' }).waitFor()
  return new URL(page.url()).pathname
}

async function scan(page: Page, label: string) {
  await page.waitForLoadState('networkidle')
  // Contrast is measured on final colours, not mid-way through a fade or skeleton pulse.
  await page.waitForFunction(() => document.getAnimations().every((a: Animation) => a.playState !== 'running' || a.effect?.getComputedTiming().iterations === Infinity), null, { timeout: 5_000 }).catch(() => undefined)
  await page.waitForTimeout(150)
  const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze()
  const serious = result.violations.filter((v) => v.impact === 'serious' || v.impact === 'critical')
  if (process.env.A11Y_REPORT) {
    for (const v of result.violations) {
      appendFileSync(process.env.A11Y_REPORT, JSON.stringify({ page: label, id: v.id, impact: v.impact, help: v.help, nodes: v.nodes.map((n) => ({ target: n.target.join(' '), html: n.html, summary: n.failureSummary })) }) + '\n')
    }
  }
  await test.info().attach(`axe-${label}.json`, { body: JSON.stringify(result.violations, null, 2), contentType: 'application/json' })
  expect.soft(serious.map((v) => `${v.id} (${v.impact}): ${v.help} — ${v.nodes.slice(0, 4).map((n) => n.target.join(' ') + ' «' + (n.html ?? '').slice(0, 90) + '»').join(' | ')}`), `${label}`).toEqual([])
}

for (const theme of ['light', 'dark'] as const) {
  test(`main routes have no serious accessibility violations (${theme})`, async ({ page }) => {
    await page.addInitScript((t) => window.localStorage.setItem('opexos.theme', t), theme)
    await page.goto('/demo-paper/login')
    await scan(page, `${theme}-login`)
    await signIn(page, 'demo-paper', 'pm@demo-paper.demo')

    const study = await studyUrl(page, 'demo-paper', 'TS-RC-01')
    const routes: [string, string][] = [
      ['dashboard', '/demo-paper'],
      ['sites', '/demo-paper/sites'],
      ['projects', '/demo-paper/projects'],
      ['studies', '/demo-paper/studies'],
      ['study-wizard', '/demo-paper/studies/new'],
      ['study-overview', study],
      ['study-observations', `${study}?tab=observations`],
      ['study-analysis', `${study}?tab=analysis`],
      ['study-kpis', `${study}?tab=kpis`],
      ['study-patterns', `${study}?tab=patterns`],
      ['study-findings', `${study}?tab=findings`],
      ['study-reports', `${study}?tab=reports`],
      ['capture', `${study}/capture`],
      ['findings', '/demo-paper/findings'],
      ['actions', '/demo-paper/actions'],
      ['reports', '/demo-paper/reports'],
      ['process-library', '/demo-paper/processes'],
      ['master-data', '/demo-paper/settings/master-data'],
      ['kpi-definitions', '/demo-paper/settings/kpis'],
      ['ai-review', '/demo-paper/ai'],
    ]
    for (const [name, path] of routes) {
      await page.goto(path)
      await scan(page, `${theme}-${name}`)
    }
  })
}

test('administration pages (tenant admin)', async ({ page }) => {
  await signIn(page, 'demo-paper', 'admin@demo-paper.demo')
  for (const path of ['organizations', 'settings/users', 'settings/roles', 'settings/hierarchy', 'settings/templates', 'settings/ai', 'settings/audit']) {
    await page.goto(`/demo-paper/${path}`)
    await scan(page, path.replace('/', '-'))
  }
})

test('process map and process analysis (healthcare)', async ({ page }) => {
  await signIn(page, 'demo-health', 'consultant@demo-health.demo')
  const study = await studyUrl(page, 'demo-health', 'PS-REG-01')
  await page.goto(`${study}?tab=analysis`)
  await scan(page, 'process-analysis')
  await page.goto(`${study}/map`)
  await scan(page, 'process-map')
})

test('SMED analysis and planner', async ({ page }) => {
  await signIn(page, 'demo-pharma', 'consultant@demo-pharma.demo')
  const smed = await studyUrl(page, 'demo-pharma', 'SMED-CMP-01')
  await page.goto(`${smed}?tab=analysis`)
  await page.getByRole('table', { name: 'SMED plan per element' }).waitFor()
  await scan(page, 'smed-analysis')
})

test('line-balance analysis and yamazumi', async ({ page }) => {
  await signIn(page, 'demo-auto', 'consultant@demo-auto.demo')
  const line = await studyUrl(page, 'demo-auto', 'LB-T1-01')
  await page.goto(`${line}?tab=analysis`)
  await page.getByRole('table', { name: 'Tasks and their station' }).waitFor()
  await scan(page, 'line-balance-analysis')
})

test('platform pages', async ({ page }) => {
  await page.goto('/login')
  await page.getByRole('button', { name: 'Platform administrator sign-in' }).click()
  await page.getByLabel('Email').fill('platform@opexos.demo')
  await page.getByLabel('Password').fill(process.env.DEMO_PASSWORD ?? 'OpExOS-Demo-2026')
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  await page.waitForURL('/platform/tenants')
  await scan(page, 'platform-workspaces')
  await page.goto('/platform/about')
  await page.getByRole('table', { name: 'Failed jobs' }).waitFor()
  await scan(page, 'platform-status')
})

test('security & data settings', async ({ page }) => {
  await signIn(page, 'demo-paper', 'admin@demo-paper.demo')
  await page.goto('/demo-paper/settings/security')
  await page.getByRole('table', { name: 'Workspace exports' }).waitFor()
  await scan(page, 'settings-security')
})

test('branding settings', async ({ page }) => {
  await signIn(page, 'demo-paper', 'admin@demo-paper.demo')
  await page.goto('/demo-paper/settings/branding')
  await page.getByLabel('Preview of a report cover').waitFor()
  await scan(page, 'settings-branding')
})

test('help panel and getting started', async ({ page }) => {
  await signIn(page, 'demo-pharma', 'admin@demo-pharma.demo')
  await page.getByRole('heading', { name: 'Getting started' }).waitFor()
  await scan(page, 'dashboard-getting-started')
  await page.getByRole('button', { name: 'Help' }).click()
  await page.getByRole('dialog', { name: 'Help' }).waitFor()
  await scan(page, 'help-panel')
})
