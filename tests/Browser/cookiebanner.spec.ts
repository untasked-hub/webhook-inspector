import { expect, test } from '@playwright/test'

const provider = 'https://cookiebanner.untasked.run'
const embed = `${provider}/embed/cb_qtydh8vzjar2hfvc.js?v=2`

test.use({
  launchOptions: { executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome' },
})

test('reopens saved cookie preferences after Inertia navigation and on the blog', async ({ page }) => {
  await page.route(`${provider}/api/consent/**`, route => route.abort())
  const loader = page.locator('script[defer][src="/js/cookiebanner.js"]')
  const script = page.locator(`script[src="${embed}"]`)
  const dialog = page.locator('#cookiebanner-root').getByRole('dialog')
  const footer = page.getByRole('contentinfo')
  const preferences = footer.getByRole('link', { name: 'Cookie preferences' })

  for (const path of ['/blog', '/']) {
    const embedRequest = page.waitForRequest(embed)
    const response = await page.goto(path)
    expect(await response?.text()).toContain('<script src="/js/cookiebanner.js" defer></script>')
    expect(await response?.text()).not.toContain(embed)
    await embedRequest
    await expect(loader).toHaveCount(1)
    await expect(script).toHaveCount(1)
    await expect(dialog).toBeVisible()
  }

  await dialog.getByRole('button', { name: 'Reject optional' }).click()
  await expect(dialog).toHaveCount(0)

  const timeOrigin = await page.evaluate(() => performance.timeOrigin)
  await footer.getByRole('link', { name: 'Contact', exact: true }).click()
  await expect(page).toHaveURL(/\/contact$/)
  expect(await page.evaluate(() => performance.timeOrigin)).toBe(timeOrigin)
  await expect(preferences).toHaveAttribute('href', '#cookie-preferences')
  await expect(preferences).toHaveAttribute('data-cookiebanner-preferences', '')
  await preferences.press('Enter')
  await expect(dialog.getByRole('group', { name: 'Cookie preferences' })).toBeVisible()

  await page.goto('/blog')
  await expect(loader).toHaveCount(1)
  await expect(script).toHaveCount(1)
  await page.waitForFunction(() => 'CookieBanner' in window)
  await expect(dialog).toHaveCount(0)
  await preferences.click()
  await expect(dialog.getByRole('group', { name: 'Cookie preferences' })).toBeVisible()
})

test('runs an optional script only after consent, including on reload', async ({ page }) => {
  await page.route(`${provider}/api/consent/**`, route => route.abort())
  await page.addInitScript(() => {
    const observer = new MutationObserver(() => {
      if (!document.body) return

      observer.disconnect()
      const optionalScript = document.createElement('script')
      optionalScript.type = 'text/plain'
      optionalScript.dataset.cookieCategory = 'analytics'
      optionalScript.textContent = 'document.body.dataset.analyticsRan = "true"'
      document.body.appendChild(optionalScript)
    })
    observer.observe(document, { childList: true, subtree: true })
  })

  await page.goto('/blog')
  const dialog = page.locator('#cookiebanner-root').getByRole('dialog')
  await expect(dialog).toBeVisible()
  await expect(page.locator('body')).not.toHaveAttribute('data-analytics-ran')
  await dialog.getByRole('button', { name: 'Accept all' }).click()
  await expect(page.locator('body')).toHaveAttribute('data-analytics-ran', 'true')

  await page.reload()
  await expect(page.locator('body')).toHaveAttribute('data-analytics-ran', 'true')
  await expect(dialog).toHaveCount(0)
})
