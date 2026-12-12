import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Tags, Trash2, TriangleAlert } from 'lucide-react'
import { api, jam, rupiah, type AdminField, type PriceRule } from '../api'

const DAY_TYPE_LABEL: Record<string, string> = { weekday: 'Hari kerja', weekend: 'Akhir pekan' }
const inputClass = 'ak-input'

interface RuleForm { field_id: number; day_type: string; start_hour: number; end_hour: number; price_per_hour: string }

function overlap(a: { start_hour: number; end_hour: number }, b: { start_hour: number; end_hour: number }) {
  return a.start_hour < b.end_hour && b.start_hour < a.end_hour
}

/** Rentang jam operasional yang belum punya tarif untuk satu jenis hari. */
function coverageGaps(field: AdminField, dayType: string): string[] {
  const hours = field.operating_hours[0]
  if (!hours) return []
  const gaps: string[] = []
  let cursor = hours.open_hour
  const rules = field.price_rules
    .filter((r) => r.day_type === dayType)
    .sort((a, b) => a.start_hour - b.start_hour)
  for (const r of rules) {
    if (r.start_hour > cursor) gaps.push(`${jam(cursor)}–${jam(Math.min(r.start_hour, hours.close_hour))}`)
    cursor = Math.max(cursor, r.end_hour)
  }
  if (cursor < hours.close_hour) gaps.push(`${jam(cursor)}–${jam(hours.close_hour)}`)
  return gaps
}

export default function TarifView() {
  const queryClient = useQueryClient()
  const fieldsQuery = useQuery({ queryKey: ['admin-fields'], queryFn: () => api.adminFields() })
  const fields = fieldsQuery.data?.fields ?? []

  const [form, setForm] = useState<RuleForm>({ field_id: 0, day_type: 'weekday', start_hour: 16, end_hour: 23, price_per_hour: '130000' })
  const [editingId, setEditingId] = useState<number | null>(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['admin-fields'] })
    queryClient.invalidateQueries({ queryKey: ['venue'] })
    queryClient.invalidateQueries({ queryKey: ['schedule'] })
  }

  const save = useMutation({
    mutationFn: () => {
      const payload = {
        day_type: form.day_type,
        start_hour: form.start_hour,
        end_hour: form.end_hour,
        price_per_hour: Number(form.price_per_hour),
      }
      return editingId !== null
        ? api.updatePriceRule(editingId, payload)
        : api.createPriceRule(form.field_id || fields[0]?.id || 0, payload)
    },
    onSuccess: () => {
      setError('')
      setNotice(editingId !== null ? 'Aturan tarif diperbarui.' : 'Aturan tarif ditambahkan.')
      setEditingId(null)
      invalidate()
    },
    onError: (e: Error) => { setNotice(''); setError(e.message) },
  })

  const remove = useMutation({
    mutationFn: (id: number) => api.deletePriceRule(id),
    onSuccess: () => { setError(''); setNotice('Aturan tarif dihapus.'); if (editingId !== null) setEditingId(null); invalidate() },
    onError: (e: Error) => { setNotice(''); setError(e.message) },
  })

  function startEdit(field: AdminField, rule: PriceRule) {
    setEditingId(rule.id)
    setError(''); setNotice('')
    setForm({
      field_id: field.id, day_type: rule.day_type,
      start_hour: rule.start_hour, end_hour: rule.end_hour,
      price_per_hour: String(rule.price_per_hour),
    })
  }

  function submit() {
    setNotice('')
    const price = Number(form.price_per_hour)
    if (!Number.isInteger(price) || price <= 0) { setError('Harga per jam harus angka lebih dari 0.'); return }
    if (form.end_hour <= form.start_hour) { setError('Jam selesai harus setelah jam mulai.'); return }
    const fieldId = form.field_id || fields[0]?.id || 0
    const field = fields.find((f) => f.id === fieldId)
    const clash = field?.price_rules.find(
      (r) => r.id !== editingId && r.day_type === form.day_type && overlap(r, form),
    )
    if (clash) {
      setError(`Rentang jam tumpang tindih dengan aturan ${DAY_TYPE_LABEL[clash.day_type]} ${jam(clash.start_hour)}–${jam(clash.end_hour)} (${rupiah(clash.price_per_hour)}/jam). Sesuaikan jamnya atau ubah aturan tersebut.`)
      return
    }
    setError('')
    save.mutate()
  }

  if (fieldsQuery.isLoading) return <p className="text-sm">Memuat tarif…</p>
  if (fieldsQuery.isError) return <p className="ak-alert-error">Gagal memuat data lapangan.</p>

  return (
    <div className="space-y-6">
      {error && <p className="ak-alert-error">{error}</p>}
      {notice && <p className="ak-alert-ok">{notice}</p>}

      <section className="ak-card p-4 sm:p-5">
        <h3 className="mb-3 flex items-center gap-2 font-display text-lg font-extrabold tracking-wide uppercase">
          <Tags size={19} className="text-moss" /> {editingId !== null ? 'Ubah Aturan Tarif' : 'Tambah Aturan Tarif'}
        </h3>
        <div className="grid grid-cols-2 gap-2 text-sm lg:grid-cols-5">
          <label className="flex flex-col gap-1">
            <span className="ak-label">Lapangan</span>
            <select className={inputClass} value={form.field_id || fields[0]?.id || 0} disabled={editingId !== null}
              onChange={(e) => setForm({ ...form, field_id: Number(e.target.value) })}>
              {fields.map((f) => <option key={f.id} value={f.id}>{f.name}</option>)}
            </select>
          </label>
          <label className="flex flex-col gap-1">
            <span className="ak-label">Jenis hari</span>
            <select className={inputClass} value={form.day_type}
              onChange={(e) => setForm({ ...form, day_type: e.target.value })}>
              <option value="weekday">Hari kerja (Senin–Jumat)</option>
              <option value="weekend">Akhir pekan (Sabtu–Minggu)</option>
            </select>
          </label>
          <label className="flex flex-col gap-1">
            <span className="ak-label">Jam mulai</span>
            <input type="number" min={0} max={23} className={inputClass} value={form.start_hour}
              onChange={(e) => setForm({ ...form, start_hour: Number(e.target.value) })} />
          </label>
          <label className="flex flex-col gap-1">
            <span className="ak-label">Jam selesai</span>
            <input type="number" min={1} max={24} className={inputClass} value={form.end_hour}
              onChange={(e) => setForm({ ...form, end_hour: Number(e.target.value) })} />
          </label>
          <label className="flex flex-col gap-1">
            <span className="ak-label">Harga per jam (Rp)</span>
            <input type="number" min={1} step={1000} className={inputClass} value={form.price_per_hour}
              onChange={(e) => setForm({ ...form, price_per_hour: e.target.value })} />
          </label>
        </div>
        <div className="mt-3 flex flex-wrap items-center gap-2">
          <button className="ak-btn ak-btn-primary"
            disabled={save.isPending} onClick={submit}>
            <Plus size={14} /> {save.isPending ? 'Menyimpan…' : editingId !== null ? 'Simpan Perubahan' : 'Tambah Tarif'}
          </button>
          {editingId !== null && (
            <button className="ak-btn ak-btn-ghost"
              onClick={() => { setEditingId(null); setError('') }}>Batal ubah</button>
          )}
          <span className="ak-label">
            Berlaku {jam(form.start_hour)}–{jam(form.end_hour)} · {Number(form.price_per_hour) > 0 ? rupiah(Number(form.price_per_hour)) : 'Rp0'}/jam. Perubahan langsung tampil di halaman jadwal publik.
          </span>
        </div>
      </section>

      {fields.map((field) => (
        <section key={field.id} className="ak-card p-4 sm:p-5">
          <h3 className="mb-1 font-display text-lg font-extrabold tracking-wide uppercase">{field.name}</h3>
          <p className="mb-3 font-mono text-xs text-ink/55">
            Jam operasional {field.operating_hours[0] ? `${jam(field.operating_hours[0].open_hour)}–${jam(field.operating_hours[0].close_hour)}` : '-'}
            {field.surface ? ` · ${field.surface}` : ''}
          </p>
          {field.price_rules.length === 0 ? (
            <p className="text-sm text-ink/60">Belum ada aturan tarif. Lapangan ini belum bisa dibooking.</p>
          ) : (
            <div className="overflow-x-auto">
              <table className="ak-table">
                <thead><tr>
                  <th >Jenis hari</th><th >Jam</th>
                  <th >Harga per jam</th><th >Aksi</th>
                </tr></thead>
                <tbody>
                  {[...field.price_rules]
                    .sort((a, b) => a.day_type.localeCompare(b.day_type) || a.start_hour - b.start_hour)
                    .map((rule) => (
                      <tr key={rule.id} className={editingId === rule.id ? 'bg-lime/25' : ''}>
                        <td >{DAY_TYPE_LABEL[rule.day_type] ?? rule.day_type}</td>
                        <td className="font-mono text-xs">{jam(rule.start_hour)}–{jam(rule.end_hour)}</td>
                        <td className="font-mono font-bold">{rupiah(rule.price_per_hour)}</td>
                        <td >
                          <div className="flex gap-1">
                            <button className="ak-btn ak-btn-teal ak-btn-sm"
                              onClick={() => startEdit(field, rule)}><Pencil size={12} /> Ubah</button>
                            <button className="ak-btn ak-btn-danger ak-btn-sm"
                              onClick={() => { if (window.confirm(`Hapus tarif ${DAY_TYPE_LABEL[rule.day_type]} ${jam(rule.start_hour)}–${jam(rule.end_hour)} (${rupiah(rule.price_per_hour)}/jam) di ${field.name}?`)) remove.mutate(rule.id) }}>
                              <Trash2 size={12} /> Hapus
                            </button>
                          </div>
                        </td>
                      </tr>
                    ))}
                </tbody>
              </table>
            </div>
          )}
          {(['weekday', 'weekend'] as const).map((dayType) => {
            const gaps = coverageGaps(field, dayType)
            return gaps.length > 0 ? (
              <p key={dayType} className="mt-2 flex items-start gap-1.5 border-l-4 border-amber bg-amber/15 px-3 py-2 text-xs font-semibold text-[#8A5A12]">
                <TriangleAlert size={14} className="mt-0.5 shrink-0" />
                {DAY_TYPE_LABEL[dayType]}: jam {gaps.join(', ')} belum punya tarif — jam tersebut tidak bisa dibooking sampai tarifnya ditambahkan.
              </p>
            ) : null
          })}
        </section>
      ))}
    </div>
  )
}
