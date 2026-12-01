import { Download, FileText } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { errorMessage } from '@/components/forms/serverErrors'
import { ImportPanel } from '@/components/shared/ImportPanel'
import { PageHeader } from '@/components/shared/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { type ImportType, importTypeLabel, pdfReports } from '@/features/imports/api'
import { adminApi } from '@/features/results/api'
import { studentsApi } from '@/features/students/api'
import { cn } from '@/lib/utils'

const types: Array<{ type: ImportType; invalidate: string[] }> = [
  { type: 'students', invalidate: ['students', 'enrollments'] },
  { type: 'teachers', invalidate: ['teachers'] },
  { type: 'groups', invalidate: ['groups', 'options'] },
]

export default function ImportExportPage() {
  const [active, setActive] = useState<ImportType>('students')
  const run = (action: () => Promise<void>) => action().catch((error) => toast.error(errorMessage(error)))
  const current = types.find((item) => item.type === active)!

  return (
    <div className="space-y-6">
      <PageHeader title="Import / Eksport" description="Excel (.xlsx) fayllar bilan ishlash va PDF hisobotlar. Tarifingizda tegishli imkoniyat yoqilgan bo‘lishi kerak." />
      <div className="grid gap-4 lg:grid-cols-[1.4fr_1fr]">
        <Card>
          <CardHeader>
            <CardTitle>Import</CardTitle>
            <div className="flex flex-wrap gap-1 pt-2" role="tablist">
              {types.map((item) => (
                <button
                  key={item.type}
                  role="tab"
                  aria-selected={active === item.type}
                  onClick={() => setActive(item.type)}
                  className={cn('rounded-lg px-3 py-1.5 text-sm', active === item.type ? 'bg-primary text-primary-foreground' : 'bg-muted hover:bg-accent')}
                >
                  {importTypeLabel[item.type]}
                </button>
              ))}
            </div>
          </CardHeader>
          <CardContent>
            <ImportPanel key={active} area="admin" type={active} invalidate={current.invalidate} />
          </CardContent>
        </Card>
        <Card>
          <CardHeader>
            <CardTitle>Eksport</CardTitle>
            <CardDescription>Fayllar serverda joriy tashkilot ma’lumotlaridan yaratiladi.</CardDescription>
          </CardHeader>
          <CardContent className="grid gap-2">
            <Button variant="outline" onClick={() => run(() => studentsApi.export())}>
              <Download /> Talabalar ro‘yxati (.xlsx)
            </Button>
            <Button variant="outline" onClick={() => run(() => adminApi.exportResults())}>
              <Download /> Barcha natijalar (.xlsx)
            </Button>
            <Button variant="outline" onClick={() => run(() => pdfReports.institution())}>
              <FileText /> Tashkilot hisoboti (PDF)
            </Button>
            <p className="text-xs text-muted-foreground">Guruh va talaba PDF hisobotlari tegishli sahifalarda mavjud.</p>
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
