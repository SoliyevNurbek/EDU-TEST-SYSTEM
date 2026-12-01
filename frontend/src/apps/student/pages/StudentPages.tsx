import { useMutation, useQuery } from '@tanstack/react-query'
import { CheckCircle2, CircleDashed, Clock, PlayCircle, Trophy, XCircle } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { errorMessage } from '@/components/forms/serverErrors'
import { RankingTable } from '@/components/shared/ResultsView'
import { EmptyState, ErrorState, LoadingBlock, PageHeader, StatCard } from '@/components/shared/states'
import { DataTable } from '@/components/tables/DataTable'
import { StatusBadge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Progress } from '@/components/ui/misc'
import { studentApi } from '@/features/attempts/api'
import { useListParams } from '@/hooks/useListParams'
import { formatDateTime, formatDuration, formatPercent } from '@/lib/utils'
import type { Attempt, EduTest, Result } from '@/types/api'

export function StudentDashboardPage() {
  const query = useQuery({ queryKey: ['student', 'dashboard'], queryFn: studentApi.dashboard })
  const data = query.data

  if (query.error) return <ErrorState error={query.error} onRetry={() => query.refetch()} />

  return (
    <div className="space-y-5">
      <PageHeader title="Bosh sahifa" description={data?.groups.length ? `Guruh: ${data.groups.map((group) => group.name).join(', ')}` : undefined} />
      {data?.in_progress.map((attempt) => (
        <Link key={attempt.id} to={`/student/attempts/${attempt.id}`} className="flex items-center gap-3 rounded-xl border border-primary/40 bg-primary/8 p-4">
          <PlayCircle className="size-6 shrink-0 text-primary" />
          <div className="min-w-0 flex-1">
            <p className="truncate font-medium">{attempt.test} — davom ettirish</p>
            <p className="text-xs text-muted-foreground">Tugaydi: {formatDateTime(attempt.expires_at)}</p>
          </div>
        </Link>
      ))}
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="Mavjud testlar" value={data?.available_tests ?? 0} loading={query.isLoading} />
        <StatCard label="Topshirilgan" value={data?.tests_taken ?? 0} loading={query.isLoading} />
        <StatCard label="O‘rtacha natija" value={formatPercent(data?.average_percentage)} loading={query.isLoading} />
        <StatCard label="Eng yaxshi" value={formatPercent(data?.best_percentage)} loading={query.isLoading} />
      </div>
      <Button asChild size="lg" className="w-full sm:w-auto">
        <Link to="/student/tests">Testlarni ko‘rish</Link>
      </Button>
      <Card>
        <CardHeader>
          <CardTitle>So‘nggi natijalar</CardTitle>
        </CardHeader>
        <CardContent className="space-y-1">
          {query.isLoading && <LoadingBlock rows={3} className="p-0" />}
          {data?.recent_results.length === 0 && <p className="text-sm text-muted-foreground">Hali test topshirmagansiz.</p>}
          {data?.recent_results.map((result) => (
            <Link key={result.id} to={`/student/results/${result.id}`} className="flex items-center justify-between rounded-lg p-2 hover:bg-accent">
              <span className="truncate text-sm">{result.test?.title}</span>
              <span className="font-semibold tabular-nums">{formatPercent(result.percentage)}</span>
            </Link>
          ))}
        </CardContent>
      </Card>
    </div>
  )
}

function TestCard({ test }: { test: EduTest }) {
  const navigate = useNavigate()
  const attemptsLeft = test.attempt_limit - (test.my_attempts_count ?? 0)
  const notStarted = test.starts_at ? new Date(test.starts_at) > new Date() : false
  const start = useMutation({
    mutationFn: () => studentApi.start(test.id),
    onSuccess: (attempt) => navigate(`/student/attempts/${attempt.id}`),
    onError: (error) => toast.error(errorMessage(error)),
  })

  return (
    <Card>
      <CardContent className="space-y-3 p-4">
        <div>
          <p className="font-semibold">{test.title}</p>
          <p className="text-sm text-muted-foreground">{test.subject?.name}</p>
        </div>
        <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
          <span className="flex items-center gap-1">
            <Clock className="size-3" /> {test.duration_minutes} daqiqa
          </span>
          <span>{test.question_count} ta savol</span>
          <span>
            Urinish: {test.my_attempts_count ?? 0}/{test.attempt_limit}
          </span>
          {test.ends_at && <span>{formatDateTime(test.ends_at)} gacha</span>}
        </div>
        {test.description && <p className="text-sm">{test.description}</p>}
        <Button className="w-full" size="lg" disabled={attemptsLeft <= 0 || notStarted} loading={start.isPending} onClick={() => start.mutate()}>
          {notStarted ? `${formatDateTime(test.starts_at)} da ochiladi` : attemptsLeft <= 0 ? 'Urinishlar tugagan' : (test.my_attempts_count ?? 0) > 0 ? 'Boshlash / davom ettirish' : 'Testni boshlash'}
        </Button>
      </CardContent>
    </Card>
  )
}

export function AvailableTestsPage() {
  const list = useListParams({ sort: 'ends_at' })
  const query = useQuery({ queryKey: ['student', 'tests', list.params], queryFn: () => studentApi.tests(list.params) })

  return (
    <div className="space-y-4">
      <PageHeader title="Mavjud testlar" description="Vaqt server tomonidan hisoblanadi. Internet uzilsa ham javoblaringiz saqlanadi." />
      {query.isLoading ? (
        <LoadingBlock />
      ) : query.error ? (
        <ErrorState error={query.error} onRetry={() => query.refetch()} />
      ) : query.data?.data.length === 0 ? (
        <EmptyState title="Hozircha test yo‘q" description="Yangi test e’lon qilinganda bildirishnoma olasiz." />
      ) : (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {query.data?.data.map((test) => <TestCard key={test.id} test={test} />)}
        </div>
      )}
    </div>
  )
}

export function HistoryPage() {
  const list = useListParams({ sort: '-started_at' })
  const query = useQuery({ queryKey: ['student', 'attempts', list.params], queryFn: () => studentApi.attempts(list.params) })
  const navigate = useNavigate()

  return (
    <div>
      <PageHeader title="Testlar tarixi" />
      <DataTable<Attempt>
        data={query.data}
        isLoading={query.isLoading}
        error={query.error}
        onRetry={() => query.refetch()}
        list={list}
        onRowClick={(row) => row.status === 'in_progress' && row.remaining_seconds > 0 && navigate(`/student/attempts/${row.id}`)}
        columns={[
          { key: 'test', header: 'Test', cell: (row) => <span className="font-medium">{row.test?.title}</span> },
          { key: 'started', header: 'Boshlangan', sortKey: 'started_at', cell: (row) => formatDateTime(row.started_at) },
          { key: 'answers', header: 'Javoblar', cell: (row) => `${row.answered_count ?? 0} / ${row.question_total}` },
          { key: 'status', header: 'Holat', cell: (row) => <StatusBadge status={row.status} /> },
        ]}
      />
    </div>
  )
}

export function MyResultsPage() {
  const list = useListParams({ sort: '-created_at' })
  const query = useQuery({ queryKey: ['student', 'results', list.params], queryFn: () => studentApi.results(list.params) })
  const navigate = useNavigate()

  return (
    <div>
      <PageHeader title="Natijalarim" />
      <DataTable<Result>
        data={query.data}
        isLoading={query.isLoading}
        error={query.error}
        onRetry={() => query.refetch()}
        list={list}
        onRowClick={(row) => navigate(`/student/results/${row.id}`)}
        columns={[
          { key: 'test', header: 'Test', cell: (row) => <span className="font-medium">{row.test?.title}</span> },
          { key: 'percentage', header: 'Natija', sortKey: 'percentage', cell: (row) => <span className="font-semibold tabular-nums">{formatPercent(row.percentage)}</span> },
          { key: 'passed', header: 'Holat', cell: (row) => (row.passed === null ? '—' : <StatusBadge status={row.passed ? 'passed' : 'failed'} />) },
          { key: 'date', header: 'Sana', sortKey: 'created_at', cell: (row) => formatDateTime(row.submitted_at) },
        ]}
      />
    </div>
  )
}

export function ResultDetailPage() {
  const id = Number(useParams().id)
  const query = useQuery({ queryKey: ['student', 'result', id], queryFn: () => studentApi.result(id) })

  if (query.isLoading) return <LoadingBlock rows={6} />
  if (query.error || !query.data) return <ErrorState error={query.error} onRetry={() => query.refetch()} />

  const { data: result, breakdown } = query.data
  const total = result.correct_answers + result.incorrect_answers + result.unanswered_answers

  return (
    <div className="mx-auto max-w-3xl space-y-5">
      <Card className={result.passed ? 'border-success/40' : result.passed === false ? 'border-destructive/40' : ''}>
        <CardContent className="flex flex-col items-center gap-3 p-6 text-center">
          {result.passed ? <CheckCircle2 className="size-10 text-success" /> : <Trophy className="size-10 text-primary" />}
          <p className="text-sm text-muted-foreground">{result.test?.title}</p>
          <p className="text-5xl font-bold tabular-nums">{formatPercent(result.percentage)}</p>
          {result.passed !== null && <StatusBadge status={result.passed ? 'passed' : 'failed'} />}
          <Progress value={result.percentage} className="max-w-xs" />
        </CardContent>
      </Card>
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <StatCard label="To‘g‘ri" value={`${result.correct_answers}/${total}`} />
        <StatCard label="Xato" value={result.incorrect_answers} />
        <StatCard label="Javobsiz" value={result.unanswered_answers} />
        <StatCard label="Sarflangan vaqt" value={formatDuration(result.elapsed_seconds)} />
      </div>
      {breakdown ? (
        <Card>
          <CardHeader>
            <CardTitle>Savollar bo‘yicha</CardTitle>
          </CardHeader>
          <CardContent className="space-y-2">
            {breakdown.map((item, index) => (
              <div key={item.question_id} className="flex items-start gap-3 rounded-lg border p-3 text-sm">
                {!item.answered ? <CircleDashed className="mt-0.5 size-4 shrink-0 text-muted-foreground" /> : item.is_correct ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-success" /> : <XCircle className="mt-0.5 size-4 shrink-0 text-destructive" />}
                <span className="flex-1">
                  {index + 1}. {item.prompt}
                </span>
                <span className="shrink-0 text-xs text-muted-foreground">{item.is_correct ? `+${item.points}` : 0}</span>
              </div>
            ))}
          </CardContent>
        </Card>
      ) : (
        <p className="text-center text-sm text-muted-foreground">Bu test uchun batafsil tahlil yopilgan.</p>
      )}
      <Button asChild variant="outline" className="w-full">
        <Link to="/student/results">Barcha natijalar</Link>
      </Button>
    </div>
  )
}

export function MyRankingsPage() {
  const [groupScope, setGroupScope] = useState(false)
  const query = useQuery({ queryKey: ['student', 'rankings', groupScope], queryFn: () => studentApi.rankings(groupScope) })

  return (
    <div className="space-y-4">
      <PageHeader title="Reyting" />
      <div className="inline-flex rounded-lg border bg-card p-1">
        <Button size="sm" variant={groupScope ? 'ghost' : 'default'} onClick={() => setGroupScope(false)}>
          Tashkilot
        </Button>
        <Button size="sm" variant={groupScope ? 'default' : 'ghost'} onClick={() => setGroupScope(true)}>
          Guruhim
        </Button>
      </div>
      {query.isLoading ? (
        <LoadingBlock />
      ) : query.error ? (
        <ErrorState error={query.error} />
      ) : (
        <>
          {query.data?.me && (
            <Card className="border-primary/40">
              <CardContent className="flex items-center justify-between p-4">
                <span>
                  Sizning o‘rningiz: <b className="text-lg">#{query.data.me.rank}</b>
                </span>
                <span className="text-lg font-semibold">{formatPercent(query.data.me.average_percentage)}</span>
              </CardContent>
            </Card>
          )}
          {query.data?.top.length ? <RankingTable rows={query.data.top} highlightId={query.data.me?.student_id} /> : <EmptyState title="Reyting hali shakllanmagan" />}
        </>
      )}
    </div>
  )
}
