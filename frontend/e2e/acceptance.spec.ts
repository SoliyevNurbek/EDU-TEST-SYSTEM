import { expect, type Page, test } from '@playwright/test'

/**
 * Final acceptance flow on the real API and database, through the UI:
 * superadmin → institution, plan and subscription; admin → academic structure,
 * teacher and student; teacher → question and test; student → takes the test;
 * reports (PDF/XLSX), plan limit and tenant isolation.
 */
const run = Date.now().toString().slice(-6)
const institutionCode = `ACC-${run}`
const adminEmail = `admin.${run}@acceptance.test`
const teacherEmail = `teacher.${run}@acceptance.test`
const studentNumber = `AC${run}`
const password = 'Accept2026x'
const apiBase = process.env.E2E_API_URL ?? 'http://localhost:8000/api/v1'
const superadminLogin = process.env.E2E_SUPERADMIN_LOGIN ?? 'superadmin@sample.test'
const superadminPassword = process.env.E2E_SUPERADMIN_PASSWORD ?? 'password'
const appOrigin = (process.env.E2E_BASE_URL ?? 'http://localhost:5173').replace(/\/+$/, '')

test.describe.configure({ mode: 'serial', timeout: 300_000 })

async function login(page: Page, loginName: string, secret: string) {
  await page.goto('/auth/login')
  await page.getByLabel('Email yoki student raqami').fill(loginName)
  await page.getByLabel('Parol').fill(secret)
  await page.getByRole('button', { name: 'Kirish' }).click()
  // Wait for the session to be established; navigating away earlier aborts the login request.
  await expect(page).not.toHaveURL(/\/auth\/login/)
}

async function logout(page: Page) {
  await page.getByRole('button', { name: 'Profil menyusi' }).click()
  await page.getByRole('menuitem', { name: 'Chiqish' }).click()
  await expect(page).toHaveURL(/\/auth\/login/)
}

async function openCreateDialog(page: Page, path: string) {
  await page.goto(path)
  await page.getByRole('button', { name: 'Qo‘shish' }).click()

  return page.getByRole('dialog')
}

async function save(page: Page, toast: RegExp) {
  await page.getByRole('dialog').getByRole('button', { name: 'Saqlash' }).click()
  await expect(page.getByText(toast).filter({ visible: true }).first()).toBeVisible()
}

test('complete business flow across all roles', async ({ page }) => {
  // 1–3. Superadmin: plan, institution with its admin, subscription
  await login(page, superadminLogin, superadminPassword)
  await expect(page).toHaveURL(/\/superadmin$/)

  let dialog = await openCreateDialog(page, '/superadmin/plans')
  await dialog.getByLabel('Nomi').fill(`Tiny ${run}`)
  await dialog.getByLabel('Kod').fill(`tiny-${run}`)
  await dialog.getByLabel('Narx').fill('100000')
  await dialog.getByLabel('Maks. talabalar').fill('1')
  await dialog.getByRole('button', { name: 'Excel import / eksport' }).click()
  await dialog.getByRole('button', { name: 'PDF hisobotlar' }).click()
  await save(page, /Tarif qo‘shildi/)

  dialog = await openCreateDialog(page, '/superadmin/institutions')
  await dialog.getByLabel('Nomi').fill(`Qabul Akademiyasi ${run}`)
  await dialog.getByLabel('Kod', { exact: true }).fill(institutionCode)
  await dialog.getByLabel('Administrator F.I.Sh.').fill('Qabul Admin')
  await dialog.getByLabel('Administrator email').fill(adminEmail)
  await dialog.getByLabel('Administrator paroli').fill(password)
  await save(page, /Tashkilot qo‘shildi/)

  await page.getByText(`Qabul Akademiyasi ${run}`).filter({ visible: true }).first().click()
  await expect(page).toHaveURL(/\/superadmin\/institutions\/\d+$/)
  const planValue = await page.getByLabel('Tarif').locator('option', { hasText: `Tiny ${run}` }).getAttribute('value')
  await page.getByLabel('Tarif').selectOption(planValue!)
  await page.getByRole('button', { name: 'Obunani faollashtirish' }).click()
  await expect(page.getByText('Tarif: Tiny ' + run)).toBeVisible()
  await logout(page)

  // 4–9. Admin: subject, direction, year, group, teacher (+assignment), student
  await login(page, adminEmail, password)
  await expect(page).toHaveURL(/\/admin$/)

  dialog = await openCreateDialog(page, '/admin/subjects')
  await dialog.getByLabel('Nomi').fill('Matematika')
  await dialog.getByLabel('Kod').fill('MATH')
  await save(page, /Fan qo‘shildi/)

  dialog = await openCreateDialog(page, '/admin/directions')
  await dialog.getByLabel('Nomi').fill('Aniq fanlar')
  await dialog.getByLabel('Kod').fill('ANIQ')
  await dialog.getByRole('button', { name: /Matematika/ }).click()
  await save(page, /Yo‘nalish qo‘shildi/)

  dialog = await openCreateDialog(page, '/admin/academic-years')
  await dialog.getByLabel('Nomi').fill('2026-2027')
  await dialog.getByLabel('Boshlanish').fill('2026-09-01')
  await dialog.getByLabel('Tugash').fill('2027-06-30')
  await save(page, /O‘quv yili qo‘shildi/)

  dialog = await openCreateDialog(page, '/admin/groups')
  await dialog.getByLabel('Nomi').fill('A-101')
  await dialog.getByLabel('Yo‘nalish').selectOption({ label: 'Aniq fanlar' })
  await dialog.getByLabel('O‘quv yili').selectOption({ label: '2026-2027' })
  await save(page, /Guruh qo‘shildi/)

  dialog = await openCreateDialog(page, '/admin/teachers')
  await dialog.getByLabel('F.I.Sh.').fill('Qabul O‘qituvchi')
  await dialog.getByLabel('Email').fill(teacherEmail)
  await dialog.getByLabel('Parol').fill(password)
  await save(page, /O‘qituvchi qo‘shildi/)
  await page.getByRole('button', { name: 'Fanlar' }).filter({ visible: true }).first().click()
  dialog = page.getByRole('dialog')
  await dialog.getByLabel('Fan').selectOption({ label: 'Matematika (MATH)' })
  await dialog.getByLabel('Guruh').selectOption({ label: 'A-101' })
  await dialog.getByRole('button', { name: 'Biriktirish' }).click()
  await expect(dialog.getByText('Matematika', { exact: true })).toBeVisible()
  await page.keyboard.press('Escape')

  dialog = await openCreateDialog(page, '/admin/students')
  await dialog.getByLabel('F.I.Sh.').fill('Qabul Talaba')
  await dialog.getByLabel('Student raqami').fill(studentNumber)
  await dialog.getByLabel('Email').fill(`student.${run}@acceptance.test`)
  await dialog.getByLabel('Guruh').selectOption({ label: 'A-101' })
  await dialog.getByLabel('Parol').fill(password)
  await save(page, /Talaba qo‘shildi/)

  // 24. Plan limit: the Tiny plan allows one student
  dialog = await openCreateDialog(page, '/admin/students')
  await dialog.getByLabel('F.I.Sh.').fill('Ortiqcha Talaba')
  await dialog.getByLabel('Student raqami').fill(`AX${run}`)
  await dialog.getByLabel('Email').fill(`extra.${run}@acceptance.test`)
  await dialog.getByLabel('Parol').fill(password)
  await dialog.getByRole('button', { name: 'Saqlash' }).click()
  await expect(page.getByText(/plan allows 1 students/)).toBeVisible()
  await page.keyboard.press('Escape')
  await logout(page)

  // 10–13. Teacher: question, test, assignment, publish
  await login(page, teacherEmail, password)
  await expect(page).toHaveURL(/\/teacher$/)
  await page.goto('/teacher/questions/new')
  await page.getByLabel('Fan').selectOption({ label: 'Matematika' })
  await page.getByLabel('Savol matni').fill('Oʻzbekistonda nechta viloyat bor?')
  for (const [index, text] of ['12', '13', '14', '11'].entries()) {
    await page.getByPlaceholder(`${String.fromCharCode(65 + index)} variant`).fill(text)
  }
  await page.getByRole('button', { name: 'Saqlash' }).click()
  await expect(page).toHaveURL(/\/teacher\/questions$/)

  await page.goto('/teacher/tests/new')
  await page.getByLabel('Nomi').fill(`Qabul testi ${run}`)
  await page.getByLabel('Fan').selectOption({ label: 'Matematika' })
  await page.getByLabel('Davomiylik (daq.)').fill('5')
  await page.getByText('Oʻzbekistonda nechta viloyat bor?').click()
  await page.getByRole('button', { name: 'Saqlash' }).click()
  await expect(page.getByRole('heading', { name: `Qabul testi ${run}` })).toBeVisible()
  await page.getByLabel('Guruh').selectOption({ label: 'A-101' })
  await page.getByRole('button', { name: 'Biriktirish' }).click()
  await expect(page.getByText('Guruh: A-101')).toBeVisible()
  await page.getByRole('button', { name: /E’lon qilish/ }).filter({ visible: true }).first().click()
  await page.getByRole('dialog').getByRole('button', { name: 'E’lon qilish' }).click()
  await expect(page.getByText('E’lon qilingan').filter({ visible: true }).first()).toBeVisible()
  await logout(page)

  // 14–20. Student: notification, take test (autosave, timer), submit, graded result
  await login(page, studentNumber, password)
  await expect(page).toHaveURL(/\/student$/)
  await page.goto('/student/notifications')
  await expect(page.getByText(`Yangi test: Qabul testi ${run}`)).toBeVisible()
  await page.goto('/student/tests')
  await page.locator('div.rounded-xl', { hasText: `Qabul testi ${run}` }).filter({ visible: true }).first().getByRole('button', { name: /boshlash/i }).click()
  await expect(page).toHaveURL(/\/student\/attempts\/\d+/)
  const attemptUrl = page.url()
  await expect(page.getByLabel('Qolgan vaqt')).toContainText(/0[45]:\d\d/)
  await page.getByRole('radio', { name: /12/ }).click()
  await expect(page.getByText('Saqlandi')).toBeVisible()
  await page.reload()
  await expect(page.getByText('Javob berildi: 1 / 1')).toBeVisible()
  await page.getByRole('button', { name: 'Yakunlash' }).filter({ visible: true }).first().click()
  await page.getByRole('dialog').getByRole('button', { name: 'Yakunlash' }).click()
  await expect(page).toHaveURL(/\/student\/results\/\d+/)
  await expect(page.getByText('100%').filter({ visible: true }).first()).toBeVisible()
  await expect(page.getByText('O‘tdi').filter({ visible: true }).first()).toBeVisible()

  // 25. Cross-tenant: this student's session cannot read the sample institution's data
  const foreign = await page.request.get(`${apiBase}/student/attempts/1`, { headers: { Accept: 'application/json', Referer: `${appOrigin}/` } })
  expect([403, 404]).toContain(foreign.status())
  const ownAttempt = await page.request.get(`${apiBase}/student/attempts/${attemptUrl.split('/').pop()}`, { headers: { Accept: 'application/json', Referer: `${appOrigin}/` } })
  expect(ownAttempt.status()).toBe(200)
  await logout(page)

  // 21–23. Teacher analytics and PDF; admin XLSX and PDF
  await login(page, teacherEmail, password)
  await page.goto('/teacher/results')
  await expect(page.getByText('Qabul Talaba').filter({ visible: true }).first()).toBeVisible()
  await page.goto('/teacher/tests')
  await page.getByText(`Qabul testi ${run}`).filter({ visible: true }).first().click()
  await expect(page.getByText('100.0%').or(page.getByText('100%')).filter({ visible: true }).first()).toBeVisible()
  const testPdf = page.waitForEvent('download')
  await page.getByRole('button', { name: 'PDF' }).click()
  expect((await testPdf).suggestedFilename()).toMatch(/\.pdf$/)
  await logout(page)

  await login(page, adminEmail, password)
  await page.goto('/admin/results')
  const xlsx = page.waitForEvent('download')
  await page.getByRole('button', { name: /Excel/ }).click()
  expect((await xlsx).suggestedFilename()).toBe('results.xlsx')
  await page.goto('/admin/reports')
  const reportPdf = page.waitForEvent('download')
  await page.getByRole('button', { name: 'PDF hisobot' }).click()
  expect((await reportPdf).suggestedFilename()).toBe('tashkilot-hisoboti.pdf')
})
