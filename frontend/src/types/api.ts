/**
 * Types mirroring the backend contract (backend/docs/openapi.yaml, version 1.0.0).
 */
export const API_CONTRACT_VERSION = '1.1.0'

export type Role = 'superadmin' | 'admin' | 'teacher' | 'student'

export interface Paginated<T> {
  data: T[]
  links: { first: string | null; last: string | null; prev: string | null; next: string | null }
  meta: { current_page: number; last_page: number; per_page: number; total: number; from: number | null; to: number | null }
}

/** Laravel's raw paginator (endpoints that return the paginator without a resource). */
export interface RawPaginated<T> {
  data: T[]
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
}

export interface DataEnvelope<T> {
  data: T
}

export interface ApiErrorBody {
  message: string
  errors?: Record<string, string[]>
}

export interface Ref {
  id: number
  name: string
}

export interface User {
  id: number
  name: string
  email: string
  student_number: string | null
  phone: string | null
  status: 'active' | 'disabled'
  role: Role | null
  institution_id: number | null
  institution?: { id: number; name: string; code: string } | null
  groups?: Array<{ id: number; name: string; enrollment_id: number }>
  assignments?: Array<{ id: number; subject: Ref | null; group: Ref | null }>
  last_login_at: string | null
  created_at: string | null
}

export interface Domain {
  id: number
  domain: string
  is_primary: boolean
  verified_at: string | null
}

export interface Plan {
  id: number
  name: string
  code: string
  price: number
  currency: string
  billing_period: 'monthly' | 'yearly'
  max_students: number | null
  max_teachers: number | null
  max_groups: number | null
  max_tests: number | null
  storage_limit_mb: number | null
  features: PlanFeature[]
  is_active: boolean
  subscriptions_count?: number
}

export type PlanFeature = 'excel_import' | 'pdf_reports' | 'question_images' | 'analytics'

export const planFeatureLabel: Record<PlanFeature, string> = {
  excel_import: 'Excel import / eksport',
  pdf_reports: 'PDF hisobotlar',
  question_images: 'Savol rasmlari',
  analytics: 'Kengaytirilgan analitika',
}

export interface PlanUsage {
  plan: { id: number; name: string; code: string } | null
  ends_at: string | null
  features: PlanFeature[]
  limits: Record<'students' | 'teachers' | 'groups' | 'tests' | 'storage_mb', { used: number; limit: number | null }>
}

export interface ImportReport {
  id: number
  type: string
  status: 'pending' | 'queued' | 'processing' | 'completed' | 'failed'
  file: string
  total: number
  created: number
  failed: number
  errors: Array<{ line: number; errors: string[] }>
  finished_at: string | null
}

export interface Subscription {
  id: number
  institution_id: number
  subscription_plan_id: number
  institution?: { id: number; name: string; code: string } | null
  plan?: Plan
  status: 'active' | 'cancelled' | 'expired'
  starts_at: string
  ends_at: string | null
}

export interface Institution {
  id: number
  name: string
  code: string
  email: string | null
  phone: string | null
  address: string | null
  timezone: string
  locale: 'uz' | 'ru' | 'en'
  status: 'active' | 'suspended'
  users_count?: number
  domains?: Domain[]
  active_subscription?: Subscription | null
  created_at: string | null
}

export interface CatalogItem {
  id: number
  name: string
  code?: string
  institution_id: number
  created_at?: string
  [key: string]: unknown
}

export interface Direction extends CatalogItem {
  code: string
  subjects?: Array<{ id: number; name: string; code: string }>
  groups_count?: number
  subjects_count?: number
}

export interface Subject extends CatalogItem {
  code: string
  questions_count?: number
}

export interface AcademicYear extends CatalogItem {
  starts_at: string
  ends_at: string
  is_current: boolean
  groups_count?: number
}

export interface Group extends CatalogItem {
  direction_id: number
  academic_year_id: number
  direction?: Ref | null
  academic_year?: Ref | null
  enrollments_count?: number
}

export interface QuestionCategory extends CatalogItem {
  subject_id: number
  subject?: Ref | null
  questions_count?: number
}

export type QuestionType = 'single_choice' | 'multiple_choice' | 'true_false'
export type Difficulty = 'easy' | 'medium' | 'hard'

export interface QuestionOption {
  id: number
  text: string
  is_correct: boolean
  position: number
}

export interface Question {
  id: number
  subject_id: number
  subject?: Ref | null
  category_id: number | null
  category?: Ref | null
  prompt: string
  type: QuestionType
  difficulty: Difficulty
  points: number
  explanation: string | null
  has_image: boolean
  image_url: string | null
  options?: QuestionOption[]
  created_at: string | null
}

export type TestStatus = 'draft' | 'published' | 'closed' | 'archived'
export type TestType = 'weekly' | 'monthly' | 'midterm' | 'final' | 'practice'

export interface TestAssignment {
  id: number
  group: Ref | null
  student: Ref | null
}

export interface EduTest {
  id: number
  title: string
  description: string | null
  type: TestType
  status: TestStatus
  subject_id: number
  subject?: Ref | null
  author?: Ref | null
  question_count: number
  duration_minutes: number
  attempt_limit: number
  pass_percentage: number
  starts_at: string | null
  ends_at: string | null
  published_at: string | null
  randomize_questions: boolean
  randomize_options: boolean
  show_results: boolean
  question_ids?: number[]
  assignments?: TestAssignment[]
  attempts_count?: number
  results_count?: number
  my_attempts_count?: number
  created_at: string | null
}

export interface AttemptQuestion {
  question_id: number
  prompt: string
  type: QuestionType
  points: number
  image_url: string | null
  options: Array<{ id: number; text: string }>
}

export type AttemptStatus = 'in_progress' | 'submitted' | 'expired'

export interface Attempt {
  id: number
  test_id: number
  test?: { id: number; title: string; duration_minutes: number } | null
  student?: { id: number; name: string; student_number: string | null } | null
  status: AttemptStatus
  started_at: string
  expires_at: string
  submitted_at: string | null
  last_activity_at: string | null
  server_time: string
  remaining_seconds: number
  question_total: number
  answered_count?: number
  questions?: AttemptQuestion[]
  answers?: Record<string, number[]>
}

export interface Result {
  id: number
  attempt_id: number
  test?: { id: number; title: string; pass_percentage: number } | null
  student?: { id: number; name: string; student_number: string | null } | null
  score: number
  percentage: number
  passed: boolean | null
  correct_answers: number
  incorrect_answers: number
  unanswered_answers: number
  elapsed_seconds: number
  submitted_at: string | null
}

export interface ResultBreakdownItem {
  question_id: number
  prompt: string
  answered: boolean
  is_correct: boolean
  points: number
}

export interface RankingRow {
  rank: number
  student_id: number
  name: string
  student_number?: string | null
  group: string | null
  average_percentage: number
  tests_taken: number
  total_score: number
}

export interface AuditLog {
  id: number
  institution_id: number | null
  actor?: { id: number; name: string; email: string } | null
  action: string
  entity_type: string
  entity_id: number | null
  metadata: Record<string, unknown> | null
  ip_address: string | null
  created_at: string
}

export interface DailyPoint {
  day: string
  results: number
  average_percentage: number
}

export interface AppNotification {
  id: string
  type: string
  data: {
    kind: string
    test_id?: number
    result_id?: number
    title?: string | null
    body?: string
    sender?: string
    percentage?: number | null
    starts_at?: string | null
    ends_at?: string | null
    duration_minutes?: number
  }
  read_at: string | null
  created_at: string
}
