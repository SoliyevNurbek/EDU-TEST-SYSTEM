import {
  Activity,
  BarChart3,
  BookOpen,
  Building2,
  CalendarRange,
  ClipboardCheck,
  ClipboardList,
  CreditCard,
  FileSpreadsheet,
  FileText,
  FolderTree,
  Gauge,
  GraduationCap,
  HeartPulse,
  History,
  LayoutDashboard,
  Layers,
  ListChecks,
  Medal,
  MonitorPlay,
  Bell,
  Settings,
  ShieldCheck,
  Trophy,
  UserCircle,
  UserCog,
  Users,
  type LucideIcon,
} from 'lucide-react'
import type { Role } from '@/types/api'

export interface NavItem {
  to: string
  label: string
  icon: LucideIcon
  /** Shown in the bottom bar on phones. */
  mobile?: boolean
}

export interface NavSection {
  title?: string
  items: NavItem[]
}

export const navigation: Record<Role, NavSection[]> = {
  superadmin: [
    { items: [{ to: '/superadmin', label: 'Boshqaruv paneli', icon: LayoutDashboard, mobile: true }] },
    {
      title: 'Tashkilotlar',
      items: [
        { to: '/superadmin/institutions', label: 'Tashkilotlar', icon: Building2, mobile: true },
        { to: '/superadmin/plans', label: 'Tarif rejalari', icon: Layers },
        { to: '/superadmin/subscriptions', label: 'Obunalar', icon: CreditCard },
        { to: '/superadmin/users', label: 'Foydalanuvchilar', icon: Users, mobile: true },
      ],
    },
    {
      title: 'Platforma',
      items: [
        { to: '/superadmin/analytics', label: 'Global analitika', icon: BarChart3 },
        { to: '/superadmin/health', label: 'Tizim holati', icon: HeartPulse, mobile: true },
        { to: '/superadmin/audit-logs', label: 'Audit jurnali', icon: ClipboardList },
        { to: '/superadmin/settings', label: 'Platforma sozlamalari', icon: Settings },
        { to: '/superadmin/security', label: 'Xavfsizlik', icon: ShieldCheck },
      ],
    },
  ],
  admin: [
    { items: [{ to: '/admin', label: 'Boshqaruv paneli', icon: LayoutDashboard, mobile: true }] },
    {
      title: 'Foydalanuvchilar',
      items: [
        { to: '/admin/students', label: 'Talabalar', icon: GraduationCap, mobile: true },
        { to: '/admin/teachers', label: 'O‘qituvchilar', icon: UserCog },
        { to: '/admin/enrollments', label: 'Guruhga biriktirish', icon: ListChecks },
      ],
    },
    {
      title: 'Akademik tuzilma',
      items: [
        { to: '/admin/directions', label: 'Yo‘nalishlar', icon: FolderTree },
        { to: '/admin/subjects', label: 'Fanlar', icon: BookOpen },
        { to: '/admin/groups', label: 'Guruhlar', icon: Users },
        { to: '/admin/academic-years', label: 'O‘quv yillari', icon: CalendarRange },
      ],
    },
    {
      title: 'Testlar va natijalar',
      items: [
        { to: '/admin/tests', label: 'Testlar', icon: ClipboardCheck, mobile: true },
        { to: '/admin/monitoring', label: 'Monitoring', icon: MonitorPlay },
        { to: '/admin/results', label: 'Natijalar', icon: FileText, mobile: true },
        { to: '/admin/rankings', label: 'Reyting', icon: Trophy },
        { to: '/admin/reports', label: 'Hisobotlar', icon: BarChart3 },
        { to: '/admin/import-export', label: 'Import / Eksport', icon: FileSpreadsheet },
      ],
    },
    {
      title: 'Tizim',
      items: [
        { to: '/admin/audit-logs', label: 'Audit jurnali', icon: ClipboardList },
        { to: '/admin/settings', label: 'Sozlamalar', icon: Settings },
      ],
    },
  ],
  teacher: [
    { items: [{ to: '/teacher', label: 'Boshqaruv paneli', icon: LayoutDashboard, mobile: true }] },
    {
      title: 'Mening sinflarim',
      items: [
        { to: '/teacher/subjects', label: 'Fanlarim', icon: BookOpen },
        { to: '/teacher/groups', label: 'Guruhlarim', icon: Users },
      ],
    },
    {
      title: 'Savollar va testlar',
      items: [
        { to: '/teacher/questions', label: 'Savollar banki', icon: Layers, mobile: true },
        { to: '/teacher/categories', label: 'Kategoriyalar', icon: FolderTree },
        { to: '/teacher/tests', label: 'Testlar', icon: ClipboardCheck, mobile: true },
        { to: '/teacher/active', label: 'Faol testlar', icon: Activity },
      ],
    },
    {
      title: 'Tahlil',
      items: [
        { to: '/teacher/results', label: 'Natijalar', icon: FileText, mobile: true },
        { to: '/teacher/performance', label: 'O‘zlashtirish', icon: Gauge },
        { to: '/teacher/reports', label: 'Hisobotlar', icon: BarChart3 },
        { to: '/teacher/profile', label: 'Profil', icon: UserCircle },
      ],
    },
  ],
  student: [
    {
      items: [
        { to: '/student', label: 'Bosh sahifa', icon: LayoutDashboard, mobile: true },
        { to: '/student/tests', label: 'Testlar', icon: ClipboardCheck, mobile: true },
        { to: '/student/history', label: 'Tarix', icon: History },
        { to: '/student/results', label: 'Natijalar', icon: FileText, mobile: true },
        { to: '/student/rankings', label: 'Reyting', icon: Medal, mobile: true },
        { to: '/student/notifications', label: 'Bildirishnomalar', icon: Bell },
        { to: '/student/profile', label: 'Profil', icon: UserCircle },
      ],
    },
  ],
}
