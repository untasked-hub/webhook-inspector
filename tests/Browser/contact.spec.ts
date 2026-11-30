import { expect, test } from '@playwright/test'

test.use({
  launchOptions: { executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome' },
})

const collector = process.env.CONTACT_SURVEY_COLLECTOR_KEY || 'bd206537'
const schemaUrl = `https://form.dragnsurvey.com/forms/v1/${collector}`
const messageKey = '6b0de4f87cc59e571a0e0b22'
const contextTag = 'dragnsurvey-form-context'

for (const width of [320, 1280]) {
  test.describe(`contact at ${width}px`, () => {
    test.use({ viewport: { width, height: 800 } })

    test('opens the embedded contact form from the public footers and supports keyboard navigation', async ({ page }) => {
      await page.goto('/')
      await page.getByRole('button', { name: 'Reject optional' }).click()
      await page.getByRole('contentinfo').getByRole('link', { name: 'Contact', exact: true }).click()
      await expect(page.getByRole('heading', { name: 'Contact Webhook Inspector' })).toBeVisible()
      const form = page.locator(contextTag)
      const email = form.getByRole('textbox', { name: 'Email', exact: true })
      const message = form.getByRole('textbox', { name: 'Message', exact: true })
      const submit = form.getByRole('button', { name: 'Submit' })

      await expect(form).toHaveAttribute('key', collector)
      await expect(page.locator('a[href^="https://form.dragnsurvey.com/survey/r/"]')).toHaveCount(0)
      await expect(email).toHaveAttribute('type', 'email')
      await expect(email).toHaveJSProperty('required', true)
      await expect(message).toHaveJSProperty('required', true)
      await email.focus()
      await page.keyboard.press('Tab')
      await expect(message).toBeFocused()
      await page.keyboard.press('Tab')
      await expect(submit).toBeFocused()
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)

      await page.goto('/blog')
      await page.getByRole('contentinfo').getByRole('link', { name: 'Contact', exact: true }).click()
      await expect(page).toHaveURL(/\/contact$/)
      await expect(email).toBeVisible()
    })

    test('validates and submits a six-line textarea against the real collector', async ({ page }) => {
      const submissions: unknown[] = []
      await page.route(`${schemaUrl}/submissions`, async route => {
        submissions.push(route.request().postDataJSON().values)
        await route.fulfill(submissions.length === 1
          ? { status: 503, json: {} }
          : { status: 201, json: { confirmation_message: 'Your message has been sent.' } })
      })
      const schemaResponse = page.waitForResponse(response => response.url() === schemaUrl && response.ok())
      await page.goto('/contact')
      await page.getByRole('button', { name: 'Reject optional' }).click()
      const { fields } = await (await schemaResponse).json()
      expect(fields).toEqual(expect.arrayContaining([
        expect.objectContaining({ key: 'email', label: 'Email', type: 'email', required: true }),
        expect.objectContaining({ key: messageKey, label: 'Message', required: true }),
      ]))

      const form = page.locator(contextTag)
      const email = form.getByRole('textbox', { name: 'Email', exact: true })
      const message = form.locator('textarea').and(form.getByRole('textbox', { name: 'Message', exact: true }))
      const submit = form.getByRole('button', { name: 'Submit' })
      await expect(message).toBeVisible()
      await expect(message).toHaveJSProperty('required', true)
      await expect(message).toHaveAttribute('name', messageKey)
      await expect(message).toHaveAttribute('rows', '6')
      await email.fill('contact-test@example.com')
      await email.press('Enter')
      await expect(message).toHaveAttribute('aria-invalid', 'true')
      await expect(message).toHaveAccessibleDescription('This field is required.')
      await expect(message).toBeFocused()
      expect(submissions).toHaveLength(0)

      await page.keyboard.type('First line')
      await page.keyboard.press('Enter')
      await page.keyboard.type('Second line')
      await expect(message).toHaveValue('First line\nSecond line')

      const visibleLines = await message.evaluate(element => {
        const style = getComputedStyle(element)
        const padding = parseFloat(style.paddingTop) + parseFloat(style.paddingBottom)
        return (element.clientHeight - padding) / parseFloat(style.lineHeight)
      })
      expect(visibleLines).toBeGreaterThanOrEqual(6)
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)

      await message.press('Tab')
      await expect(submit).toBeFocused()
      await submit.press('Enter')
      await expect(form.getByRole('alert')).toHaveText('Your message could not be sent. Please try again.')
      await expect(message).toHaveValue('First line\nSecond line')

      await submit.press('Enter')
      await expect(form.getByRole('status')).toHaveText('Your message has been sent.')
      const values = { email: 'contact-test@example.com', [messageKey]: 'First line\nSecond line' }
      expect(submissions).toEqual([values, values])
    })
  })
}
