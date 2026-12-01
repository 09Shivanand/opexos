import { ImageUp, Trash2 } from 'lucide-react'
import { useQueryClient } from '@tanstack/react-query'
import { useRef, useState } from 'react'
import { api, ApiError } from '@/lib/api'
import { useApi, useApiMutation } from '@/lib/hooks'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Field } from '@/components/ui/field'
import { Input, Select } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { Note } from '@/components/ui/stat'
import { ErrorState, LoadingState } from '@/components/ui/states'
import { toast } from '@/components/ui/toast'

interface Branding {
  company_name: string
  primary_color: string
  header_text: string | null
  footer_text: string | null
  logo_file_id: string | null
  has_logo: boolean
  paper_size: 'a4' | 'letter'
  confidentiality_label: string | null
  white_label: boolean
  white_label_allowed: boolean
  contrast_ratio: number
}

/** WCAG relative luminance contrast of white text on a colour (mirrors Branding::contrastWithWhite). */
function contrastWithWhite(hex: string): number | null {
  if (!/^#[0-9a-f]{6}$/i.test(hex)) return null
  const [r = 0, g = 0, b = 0] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255).map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4))
  const l = 0.2126 * r + 0.7152 * g + 0.0722 * b
  return 1.05 / (l + 0.05)
}

export function BrandingPage() {
  const q = useApi<Branding>('/workspace/branding')
  const logo = useApi<{ url: string | null }>(q.data?.has_logo ? '/workspace/branding/logo' : null, undefined, { key: ['logo', q.data?.logo_file_id] })
  if (q.isLoading) return <LoadingState />
  if (q.error || !q.data) return <ErrorState error={q.error} onRetry={q.refetch} />
  return <BrandingForm key={JSON.stringify(q.data)} b={q.data} logoUrl={logo.data?.url ?? null} />
}

function BrandingForm({ b, logoUrl }: { b: Branding; logoUrl: string | null }) {
  const [f, setF] = useState({
    company_name: b.company_name, primary_color: b.primary_color, header_text: b.header_text ?? '', footer_text: b.footer_text ?? '',
    paper_size: b.paper_size, confidentiality_label: b.confidentiality_label ?? '', white_label: b.white_label,
  })
  const save = useApiMutation<Record<string, unknown>>('patch', '/workspace/branding', { invalidate: ['/workspace/branding'], silentErrors: true })
  const removeLogo = useApiMutation('delete', '/workspace/branding/logo', { invalidate: ['/workspace/branding', 'logo'] })
  const qc = useQueryClient()
  const fileInput = useRef<HTMLInputElement>(null)
  const [uploading, setUploading] = useState(false)
  const err = save.error instanceof ApiError ? save.error : null
  const ratio = contrastWithWhite(f.primary_color)

  const upload = async (file: File) => {
    const form = new FormData()
    form.append('file', file)
    setUploading(true)
    try {
      await api.upload('/workspace/branding/logo', form)
      toast.success('Logo uploaded.')
      await qc.invalidateQueries({ predicate: (q) => q.queryKey[0] === '/workspace/branding' || q.queryKey[0] === 'logo' })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.field('file') ?? e.message : 'The logo could not be uploaded.')
    } finally {
      setUploading(false)
    }
  }

  return (
    <>
      <PageHeader crumbs={[{ label: 'Workspace settings' }, { label: 'Branding' }]} title="Branding"
        description="How reports and e-mails from this workspace look. The preview shows a report cover with your settings." />
      <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_26rem]">
        <div className="flex flex-col gap-6">
          <Card>
            <CardHeader title="Identity" />
            <div className="grid gap-4 p-4 sm:grid-cols-2">
              <Field label="Company name on reports" error={err?.field('company_name')}><Input value={f.company_name} onChange={(e) => setF({ ...f, company_name: e.target.value })} /></Field>
              <div className="flex items-start gap-2">
                <Field label="Brand colour" className="flex-1" error={err?.field('primary_color')}
                  hint={ratio ? `White text on it: ${ratio.toFixed(1)}:1 ${ratio >= 4.5 ? '— readable' : '— too light, needs at least 4.5:1'}` : 'Six-digit hex, e.g. #1F4E79'}>
                  <Input value={f.primary_color} onChange={(e) => setF({ ...f, primary_color: e.target.value })} className="font-mono" />
                </Field>
                <input type="color" aria-label="Pick brand colour" value={/^#[0-9a-f]{6}$/i.test(f.primary_color) ? f.primary_color.toLowerCase() : '#1f4e79'}
                  onChange={(e) => setF({ ...f, primary_color: e.target.value.toUpperCase() })} className="mt-6 h-8 w-10 shrink-0 cursor-pointer rounded border border-line bg-surface" />
              </div>
              <div className="sm:col-span-2">
                <p className="mb-1.5 text-sm font-medium text-ink">Logo</p>
                <div className="flex flex-wrap items-center gap-3">
                  <div className="flex h-14 w-40 items-center justify-center rounded-md border border-dashed border-line-strong bg-surface-sunken">
                    {logoUrl ? <img src={logoUrl} alt="Current logo" className="max-h-12 max-w-36 object-contain" /> : <span className="text-xs text-ink-muted">No logo</span>}
                  </div>
                  <input ref={fileInput} type="file" accept="image/png,image/jpeg" className="sr-only" aria-label="Logo file" onChange={(e) => e.target.files?.[0] && void upload(e.target.files[0])} />
                  <Button variant="secondary" loading={uploading} onClick={() => fileInput.current?.click()}><ImageUp /> {b.has_logo ? 'Replace' : 'Upload'}</Button>
                  {b.has_logo ? <Button variant="ghost" loading={removeLogo.isPending} onClick={() => removeLogo.mutate({})}><Trash2 /> Remove</Button> : null}
                  <span className="text-xs text-ink-muted">PNG or JPEG, up to 2 MB. Re-encoded on upload (metadata removed).</span>
                </div>
              </div>
            </div>
          </Card>
          <Card>
            <CardHeader title="Reports" />
            <div className="grid gap-4 p-4 sm:grid-cols-2">
              <Field label="Header text" optional error={err?.field('header_text')}><Input value={f.header_text} onChange={(e) => setF({ ...f, header_text: e.target.value })} placeholder="Operational Excellence Programme" /></Field>
              <Field label="Footer text" optional error={err?.field('footer_text')}><Input value={f.footer_text} onChange={(e) => setF({ ...f, footer_text: e.target.value })} placeholder="Prepared for internal use" /></Field>
              <Field label="Confidentiality label" optional error={err?.field('confidentiality_label')}><Input value={f.confidentiality_label} onChange={(e) => setF({ ...f, confidentiality_label: e.target.value })} /></Field>
              <Field label="Paper size">
                <Select value={f.paper_size} onChange={(e) => setF({ ...f, paper_size: e.target.value as Branding['paper_size'] })}><option value="a4">A4</option><option value="letter">US Letter</option></Select>
              </Field>
              <label className="flex items-center gap-2 text-sm sm:col-span-2">
                <input type="checkbox" className="size-4" disabled={!b.white_label_allowed} checked={f.white_label} onChange={(e) => setF({ ...f, white_label: e.target.checked })} />
                Hide “Prepared with OpExOS” on reports (white label)
              </label>
              {!b.white_label_allowed ? <Note className="sm:col-span-2">White-labelling is not part of this workspace’s plan.</Note> : null}
              {err && !['company_name', 'primary_color', 'header_text', 'footer_text', 'confidentiality_label'].some((k) => err.field(k)) ? <Note tone="warning" className="sm:col-span-2">{err.message}</Note> : null}
              <div className="sm:col-span-2">
                <Button loading={save.isPending} onClick={() => save.mutate({
                  company_name: f.company_name || null, primary_color: f.primary_color, header_text: f.header_text || null, footer_text: f.footer_text || null,
                  paper_size: f.paper_size, confidentiality_label: f.confidentiality_label || null, ...(b.white_label_allowed ? { white_label: f.white_label } : {}),
                })}>Save branding</Button>
              </div>
            </div>
          </Card>
        </div>
        <CoverPreview f={f} logoUrl={logoUrl} />
      </div>
    </>
  )
}

function CoverPreview({ f, logoUrl }: { f: { company_name: string; primary_color: string; header_text: string; footer_text: string; confidentiality_label: string; white_label: boolean; paper_size: string }; logoUrl: string | null }) {
  const colour = /^#[0-9a-f]{6}$/i.test(f.primary_color) ? f.primary_color : '#1F4E79'
  return (
    <figure className="xl:sticky xl:top-4 xl:self-start">
      <figcaption className="mb-2 text-sm font-medium text-ink">Report cover preview</figcaption>
      {/* A printed page is always light: fixed colours, independent of the app theme. */}
      <div className="overflow-hidden rounded-md border border-line bg-white text-[#0f172a] shadow-sm" style={{ aspectRatio: f.paper_size === 'letter' ? '8.5 / 11' : '210 / 297' }} aria-label="Preview of a report cover">
        <div className="flex items-center justify-between gap-3 px-5 py-4 text-white" style={{ background: colour }}>
          <span className="truncate text-xs font-medium opacity-90">{f.header_text || f.company_name}</span>
          {f.confidentiality_label ? <span className="shrink-0 rounded-sm border border-white/60 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider">{f.confidentiality_label}</span> : null}
        </div>
        <div className="flex h-[calc(100%-3.5rem)] flex-col px-6 py-8">
          {logoUrl ? <img src={logoUrl} alt="" className="mb-8 max-h-10 max-w-32 object-contain object-left" /> : <div className="mb-8 h-10" />}
          <p className="text-[10px] font-semibold uppercase tracking-[0.14em]" style={{ color: colour }}>Time &amp; motion study</p>
          <p className="mt-2 text-xl font-semibold leading-tight">Reel change, Paper Machine 1</p>
          <p className="mt-1 text-sm text-[#475569]">{f.company_name} · Study report</p>
          <div className="mt-6 h-1 w-12 rounded-full" style={{ background: colour }} />
          <dl className="mt-6 grid grid-cols-2 gap-x-4 gap-y-2 text-[11px]">
            <dt className="text-[#64748b]">Observations</dt><dd className="font-medium">412</dd>
            <dt className="text-[#64748b]">Standard time</dt><dd className="font-medium">14 min 36 s</dd>
            <dt className="text-[#64748b]">Waiting share</dt><dd className="font-medium">23 %</dd>
          </dl>
          <div className="mt-auto flex items-end justify-between gap-3 border-t border-[#e2e8f0] pt-3 text-[10px] text-[#64748b]">
            <span className="truncate">{f.footer_text || f.company_name}</span>
            <span className="shrink-0">{f.white_label ? 'Page 1' : 'Prepared with OpExOS · Page 1'}</span>
          </div>
        </div>
      </div>
    </figure>
  )
}
