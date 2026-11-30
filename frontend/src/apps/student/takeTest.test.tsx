import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { apiUrl, csrfUrl, server } from '@/test/server'
import { renderApp } from '@/test/render'
import type { Attempt, User } from '@/types/api'

const student = { id: 7, name: 'Ali', email: 'a@x.uz', student_number: 'ST1', phone: null, status: 'active', role: 'student', institution_id: 1, last_login_at: null, created_at: null } satisfies User

const attempt: Attempt = {
  id: 55,
  test_id: 3,
  test: { id: 3, title: 'Algebra quiz', duration_minutes: 20 },
  status: 'in_progress',
  started_at: new Date().toISOString(),
  expires_at: new Date(Date.now() + 1200_000).toISOString(),
  submitted_at: null,
  last_activity_at: null,
  server_time: new Date().toISOString(),
  remaining_seconds: 1200,
  question_total: 2,
  questions: [
    { question_id: 11, prompt: '2 + 2 = ?', type: 'single_choice', points: 1, image_url: null, options: [{ id: 101, text: '3' }, { id: 102, text: '4' }] },
    { question_id: 12, prompt: 'Pick primes', type: 'multiple_choice', points: 1, image_url: null, options: [{ id: 201, text: '2' }, { id: 202, text: '4' }, { id: 203, text: '5' }] },
  ],
  answers: {},
}

function useBackend(onSave: (body: { question_id: number; selected_option_ids: number[] }, key: string | null) => Response | Promise<Response>) {
  server.use(
    http.get(apiUrl('/auth/me'), () => HttpResponse.json({ data: student })),
    http.get(csrfUrl, () => new HttpResponse(null, { status: 204 })),
    http.get(apiUrl('/student/attempts/55'), () => HttpResponse.json({ data: attempt })),
    http.put(apiUrl('/student/attempts/55/answers'), async ({ request }) => onSave((await request.json()) as never, request.headers.get('Idempotency-Key'))),
  )
}

describe('test taking', () => {
  it('autosaves each answer with an idempotency key and never shows correct answers', async () => {
    const saves: Array<{ body: unknown; key: string | null }> = []
    useBackend((body, key) => {
      saves.push({ body, key })

      return HttpResponse.json({ data: { question_id: body.question_id, selected_option_ids: body.selected_option_ids, saved_at: new Date().toISOString(), remaining_seconds: 1190 } })
    })

    renderApp('/student/attempts/55')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('radio', { name: /4/ }))
    expect(await screen.findByText('Saqlandi')).toBeInTheDocument()
    expect(saves[0]).toMatchObject({ body: { question_id: 11, selected_option_ids: [102] } })
    expect(saves[0].key).toBeTruthy()

    await user.click(screen.getByRole('button', { name: /Keyingi/ }))
    await user.click(screen.getByRole('checkbox', { name: /2/ }))
    await user.click(screen.getByRole('checkbox', { name: /5/ }))
    await waitFor(() => expect(saves.at(-1)).toMatchObject({ body: { question_id: 12, selected_option_ids: [201, 203] } }))
    expect(new Set(saves.map((save) => save.key)).size).toBe(saves.length)
    expect(screen.getByText('Javob berildi: 2 / 2')).toBeInTheDocument()
  })

  it('keeps answers on the device while offline and resends them on reconnect', async () => {
    let online = false
    const received: number[][] = []
    useBackend((body) => {
      if (!online) return HttpResponse.error()
      received.push(body.selected_option_ids)

      return HttpResponse.json({ data: { question_id: body.question_id, selected_option_ids: body.selected_option_ids, saved_at: null, remaining_seconds: 1100 } })
    })

    renderApp('/student/attempts/55')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('radio', { name: /4/ }))
    expect(await screen.findByText(/Aloqa yo‘q/)).toBeInTheDocument()
    expect(JSON.parse(localStorage.getItem('edu-attempt-55-pending') ?? '{}')['11'].optionIds).toEqual([102])

    online = true
    window.dispatchEvent(new Event('online'))

    await waitFor(() => expect(received).toEqual([[102]]))
    expect(await screen.findByText('Saqlandi')).toBeInTheDocument()
    expect(localStorage.getItem('edu-attempt-55-pending')).toBeNull()
  })
})
