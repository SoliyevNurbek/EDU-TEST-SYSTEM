import { expect, type Page, test } from '@playwright/test'

/**
 * Full product flow on the real API with the local sample institution:
 * teacher builds and publishes a test for group M-101, the student takes it,
 * and the result is graded by the server.
 */
async function login(page: Page, loginName: string) {
  await page.goto('/auth/login')
  await page.getByLabel('Email yoki student raqami').fill(loginName)
  await page.getByLabel('Parol').fill('password')
  await page.getByRole('button', { name: 'Kirish' }).click()
}

async function logout(page: Page) {
  await page.getByRole('button', { name: 'Profil menyusi' }).click()
  await page.getByRole('menuitem', { name: 'Chiqish' }).click()
  await expect(page).toHaveURL(/\/auth\/login/)
}

test('teacher publishes a test and the student takes it', async ({ page }) => {
  const title = `E2E test ${Date.now()}`

  await login(page, 'teacher@sample.test')
  await expect(page).toHaveURL(/\/teacher$/)

  await page.goto('/teacher/tests/new')
  await page.getByLabel('Nomi').fill(title)
  await page.getByLabel('Fan').selectOption({ label: 'Mathematics' })
  await page.getByLabel('Savollar soni').fill('3')
  await page.getByLabel('Davomiylik (daq.)').fill('15')
  await page.getByRole('button', { name: 'Saqlash' }).click()
  await expect(page.getByRole('heading', { name: title })).toBeVisible()

  await page.getByLabel('Guruh').selectOption({ label: 'M-101' })
  await page.getByRole('button', { name: 'Biriktirish' }).click()
  await expect(page.getByText('Guruh: M-101')).toBeVisible()
  await page.getByRole('button', { name: /E’lon qilish/ }).filter({ visible: true }).first().click()
  await page.getByRole('dialog').getByRole('button', { name: 'E’lon qilish' }).click()
  await expect(page.getByText('E’lon qilingan').filter({ visible: true }).first()).toBeVisible()
  await logout(page)

  await login(page, 'ST000001')
  await expect(page).toHaveURL(/\/student$/)
  await page.goto('/student/tests')
  const card = page.locator('div.rounded-xl', { hasText: title }).filter({ visible: true }).first()
  await card.getByRole('button', { name: /boshlash/i }).click()
  await expect(page).toHaveURL(/\/student\/attempts\/\d+/)

  for (let question = 0; question < 3; question += 1) {
    await page.getByRole('radio').filter({ visible: true }).first().click()
    await expect(page.getByText('Saqlandi')).toBeVisible()
    if (question < 2) await page.getByRole('button', { name: /Keyingi/ }).click()
  }

  // Reload mid-test: the attempt resumes with saved answers and server time.
  await page.reload()
  await expect(page.getByText('Javob berildi: 3 / 3')).toBeVisible()

  await page.getByRole('button', { name: 'Yakunlash' }).filter({ visible: true }).first().click()
  await page.getByRole('dialog').getByRole('button', { name: 'Yakunlash' }).click()
  await expect(page).toHaveURL(/\/student\/results\/\d+/)
  await expect(page.getByText(title)).toBeVisible()
  await expect(page.getByText(/%$/).filter({ visible: true }).first()).toBeVisible()
})

test('a student cannot open another role’s area', async ({ page }) => {
  await login(page, 'student@sample.test')
  await expect(page).toHaveURL(/\/student$/)
  await page.goto('/admin/students')
  await expect(page.getByText('Ruxsat yo‘q')).toBeVisible()
})
