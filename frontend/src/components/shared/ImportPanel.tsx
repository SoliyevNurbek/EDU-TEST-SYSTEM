import { useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, FileSpreadsheet, Loader2, Upload, XCircle } from 'lucide-react'
import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { errorMessage } from '@/components/forms/serverErrors'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { type ImportArea, type ImportType, importsApi, importTypeLabel } from '@/features/imports/api'
import type { ImportReport } from '@/types/api'

/**
 * XLSX import: template download, upload, polling for queued files and a
 * row-level report. The server writes nothing unless every row is valid.
 */
export function ImportPanel({ area, type, invalidate }: { area: ImportArea; type: ImportType; invalidate: string[] }) {
  const queryClient = useQueryClient()
  const [file, setFile] = useState<File | null>(null)
  const [report, setReport] = useState<ImportReport | null>(null)
  const [busy, setBusy] = useState(false)
  const running = report && (report.status === 'queued' || report.status === 'processing' || report.status === 'pending')

  useEffect(() => {
    if (!running || !report) return
    const handle = window.setTimeout(async () => {
      try {
        setReport(await importsApi.status(area, report.id))
      } catch (error) {
        toast.error(errorMessage(error))
      }
    }, 2000)

    return () => window.clearTimeout(handle)
  }, [running, report, area])

  useEffect(() => {
    if (report?.status === 'completed') {
      toast.success(`${report.created} ta yozuv qo‘shildi`)
      invalidate.forEach((key) => void queryClient.invalidateQueries({ queryKey: [key] }))
    }
  }, [report?.status, report?.created, invalidate, queryClient])

  const upload = async () => {
    if (!file) return
    setBusy(true)
    setReport(null)
    try {
      setReport(await importsApi.start(area, type, file))
    } catch (error) {
      toast.error(errorMessage(error))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="space-y-4">
      <p className="text-sm text-muted-foreground">
        Namunadagi ustunlarni to‘ldiring (* — majburiy). Fayldagi biror qatorda xato bo‘lsa, hech narsa yozilmaydi — xatolarni tuzatib, qayta yuklang. 300 qatordan katta fayllar fonda qayta ishlanadi.
      </p>
      <Button variant="link" className="h-auto p-0" onClick={() => importsApi.template(area, type).catch((error) => toast.error(errorMessage(error)))}>
        <FileSpreadsheet /> {importTypeLabel[type]} namunasini yuklab olish (.xlsx)
      </Button>
      <Input type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" onChange={(event) => setFile(event.target.files?.[0] ?? null)} aria-label="XLSX fayl" />
      <Button disabled={!file || Boolean(running)} loading={busy} onClick={upload} className="w-full sm:w-auto">
        <Upload /> Yuklash
      </Button>

      {report && (
        <div className="space-y-2 rounded-lg border p-3 text-sm" aria-live="polite">
          <p className="flex items-center gap-2 font-medium">
            {running ? <Loader2 className="size-4 animate-spin" /> : report.status === 'completed' ? <CheckCircle2 className="size-4 text-success" /> : <XCircle className="size-4 text-destructive" />}
            {running ? `Qayta ishlanmoqda… (${report.total} qator)` : report.status === 'completed' ? `Qo‘shildi: ${report.created} / ${report.total}` : `Import bajarilmadi — ${report.failed} ta qatorda xato, hech narsa yozilmadi`}
          </p>
          {report.errors.length > 0 && (
            <ul className="max-h-56 space-y-1 overflow-y-auto text-xs text-destructive">
              {report.errors.map((row) => (
                <li key={`${row.line}-${row.errors[0]}`}>
                  {row.line > 0 ? `${row.line}-qator: ` : ''}
                  {row.errors.join('; ')}
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  )
}

export function ImportDialog({ open, onOpenChange, area, type, invalidate }: { open: boolean; onOpenChange: (open: boolean) => void; area: ImportArea; type: ImportType; invalidate: string[] }) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent title={`${importTypeLabel[type]}ni import qilish`} description="Excel (.xlsx) fayldan">
        <ImportPanel area={area} type={type} invalidate={invalidate} />
      </DialogContent>
    </Dialog>
  )
}
