import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Trash2, Users } from 'lucide-react'
import { api, jam, type Member, type MemberPayload } from '../api'

// day_of_week mengikuti Carbon: 0 = Minggu … 6 = Sabtu
const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu']
const HARI_ORDER = [1, 2, 3, 4, 5, 6, 0]
const inputClass = 'rounded-lg border border-neutral-300 px-2 py-2 text-sm'

function todayLocal(): string {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function statusMember(m: Member): { label: string; className: string } {
  const today = todayLocal()
  if (today < m.active_from) return { label: 'Belum mulai', className: 'bg-amber-100 text-amber-900' }
  if (today > m.active_until) return { label: 'Berakhir', className: 'bg-neutral-200 text-neutral-600' }
  return { label: 'Aktif', className: 'bg-emerald-100 text-emerald-900' }
}

interface MemberForm {
  team_name: string; customer_name: string; customer_wa: string; tier: string
  active_from: string; active_until: string
  has_schedule: boolean; field_id: number; day_of_week: number; start_hour: number; end_hour: number
}

function emptyForm(): MemberForm {
  const from = new Date()
  const until = new Date(from); until.setMonth(until.getMonth() + 1)
  const fmt = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
  return {
    team_name: '', customer_name: '', customer_wa: '', tier: '',
    active_from: fmt(from), active_until: fmt(until),
    has_schedule: true, field_id: 0, day_of_week: 1, start_hour: 19, end_hour: 21,
  }
}

export default function MemberView({ token }: { token: string }) {
  const queryClient = useQueryClient()
  const membersQuery = useQuery({ queryKey: ['members'], queryFn: () => api.members(token) })
  const fieldsQuery = useQuery({ queryKey: ['admin-fields'], queryFn: () => api.adminFields(token) })
  const members = membersQuery.data?.members ?? []
  const fields = fieldsQuery.data?.fields ?? []
  const fieldName = (id: number) => fields.find((f) => f.id === id)?.name ?? `Lapangan #${id}`

  const [form, setForm] = useState<MemberForm>(emptyForm)
  const [editing, setEditing] = useState<Member | null>(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['members'] })
    queryClient.invalidateQueries({ queryKey: ['schedule'] })
  }

  const save = useMutation({
    mutationFn: () => {
      const payload: MemberPayload = {
        team_name: form.team_name.trim(),
        customer_name: form.customer_name.trim(),
        customer_wa: form.customer_wa.trim(),
        tier: form.tier.trim() || null,
        active_from: form.active_from,
        active_until: form.active_until,
        schedule: form.has_schedule
          ? { field_id: form.field_id || fields[0]?.id || 0, day_of_week: form.day_of_week, start_hour: form.start_hour, end_hour: form.end_hour }
          : null,
      }
      return editing ? api.updateMember(token, editing.id, payload) : api.createMember(token, payload)
    },
    onSuccess: () => {
      setError('')
      setNotice(editing ? `Member ${form.team_name} diperbarui.` : `Member ${form.team_name} ditambahkan.`)
      setEditing(null); setForm(emptyForm())
      invalidate()
    },
    onError: (e: Error) => { setNotice(''); setError(e.message) },
  })

  const remove = useMutation({
    mutationFn: (id: number) => api.deleteMember(token, id),
    onSuccess: () => { setError(''); setNotice('Member dihapus.'); setEditing(null); setForm(emptyForm()); invalidate() },
    onError: (e: Error) => { setNotice(''); setError(e.message) },
  })

  function startEdit(m: Member) {
    const s = m.schedules[0]
    setEditing(m); setError(''); setNotice('')
    setForm({
      team_name: m.team_name, customer_name: m.customer.name, customer_wa: m.customer.phone_wa,
      tier: m.tier ?? '', active_from: m.active_from, active_until: m.active_until,
      has_schedule: !!s, field_id: s?.field_id ?? 0, day_of_week: s?.day_of_week ?? 1,
      start_hour: s?.start_hour ?? 19, end_hour: s?.end_hour ?? 21,
    })
  }

  function submit() {
    setNotice('')
    if (!form.team_name.trim()) { setError('Nama tim wajib diisi.'); return }
    if (!form.customer_name.trim()) { setError('Nama penanggung jawab wajib diisi.'); return }
    if (!form.customer_wa.trim()) { setError('Nomor WhatsApp penanggung jawab wajib diisi.'); return }
    if (!form.active_from || !form.active_until) { setError('Masa aktif wajib diisi.'); return }
    if (form.active_until < form.active_from) { setError('Tanggal akhir aktif tidak boleh sebelum tanggal mulai.'); return }
    if (form.has_schedule && form.end_hour <= form.start_hour) { setError('Jam selesai jadwal rutin harus setelah jam mulai.'); return }
    setError('')
    save.mutate()
  }

  if (membersQuery.isLoading) return <p className="text-sm">Memuat member…</p>
  if (membersQuery.isError) return <p className="rounded-lg bg-red-50 p-3 text-sm text-red-700">Gagal memuat data member.</p>

  return (
    <div className="space-y-6">
      {error && <p className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{error}</p>}
      {notice && <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{notice}</p>}

      <section className="rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm">
        <h3 className="mb-3 flex items-center gap-2 font-bold">
          <Users size={18} /> {editing ? `Ubah Member — ${editing.team_name}` : 'Tambah Member Rutin'}
        </h3>
        <div className="grid grid-cols-2 gap-2 text-sm lg:grid-cols-4">
          <label className="flex flex-col gap-1">
            <span className="text-xs text-neutral-500">Nama tim</span>
            <input className={inputClass} placeholder="cth. Garuda FC" value={form.team_name}
              onChange={(e) => setForm({ ...form, team_name: e.target.value })} />
          </label>
          <label className="flex flex-col gap-1">
            <span className="text-xs text-neutral-500">Penanggung jawab</span>
            <input className={inputClass} placeholder="Nama kapten/admin tim" value={form.customer_name}
              onChange={(e) => setForm({ ...form, customer_name: e.target.value })} />
          </label>
          <label className="flex flex-col gap-1">
            <span className="text-xs text-neutral-500">WhatsApp penanggung jawab</span>
            <input className={inputClass} placeholder="08…" value={form.customer_wa}
              onChange={(e) => setForm({ ...form, customer_wa: e.target.value })} />
          </label>
          <label className="flex flex-col gap-1">
            <span className="text-xs text-neutral-500">Paket (opsional)</span>
            <input className={inputClass} placeholder="cth. Pro / Super / Glory" value={form.tier}
              onChange={(e) => setForm({ ...form, tier: e.target.value })} />
          </label>
          <label className="flex flex-col gap-1">
            <span className="text-xs text-neutral-500">Aktif mulai</span>
            <input type="date" className={inputClass} value={form.active_from}
              onChange={(e) => setForm({ ...form, active_from: e.target.value })} />
          </label>
          <label className="flex flex-col gap-1">
            <span className="text-xs text-neutral-500">Aktif sampai</span>
            <input type="date" className={inputClass} value={form.active_until}
              onChange={(e) => setForm({ ...form, active_until: e.target.value })} />
          </label>
          <label className="col-span-2 flex items-center gap-2 self-end pb-2">
            <input type="checkbox" checked={form.has_schedule}
              onChange={(e) => setForm({ ...form, has_schedule: e.target.checked })} />
            <span>Punya jadwal rutin mingguan (slot terkunci otomatis di jadwal publik)</span>
          </label>
          {form.has_schedule && (
            <>
              <label className="flex flex-col gap-1">
                <span className="text-xs text-neutral-500">Lapangan</span>
                <select className={inputClass} value={form.field_id || fields[0]?.id || 0}
                  onChange={(e) => setForm({ ...form, field_id: Number(e.target.value) })}>
                  {fields.map((f) => <option key={f.id} value={f.id}>{f.name}</option>)}
                </select>
              </label>
              <label className="flex flex-col gap-1">
                <span className="text-xs text-neutral-500">Hari</span>
                <select className={inputClass} value={form.day_of_week}
                  onChange={(e) => setForm({ ...form, day_of_week: Number(e.target.value) })}>
                  {HARI_ORDER.map((d) => <option key={d} value={d}>{HARI[d]}</option>)}
                </select>
              </label>
              <label className="flex flex-col gap-1">
                <span className="text-xs text-neutral-500">Jam mulai</span>
                <input type="number" min={0} max={23} className={inputClass} value={form.start_hour}
                  onChange={(e) => setForm({ ...form, start_hour: Number(e.target.value) })} />
              </label>
              <label className="flex flex-col gap-1">
                <span className="text-xs text-neutral-500">Jam selesai</span>
                <input type="number" min={1} max={24} className={inputClass} value={form.end_hour}
                  onChange={(e) => setForm({ ...form, end_hour: Number(e.target.value) })} />
              </label>
            </>
          )}
        </div>
        {editing && editing.schedules.length > 1 && (
          <p className="mt-2 text-xs text-amber-800">
            Member ini punya {editing.schedules.length} jadwal rutin. Menyimpan form ini akan menyisakan jadwal yang ada di form saja.
          </p>
        )}
        <div className="mt-3 flex flex-wrap items-center gap-2">
          <button className="flex items-center gap-1 rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white disabled:opacity-40"
            disabled={save.isPending} onClick={submit}>
            <Plus size={14} /> {save.isPending ? 'Menyimpan…' : editing ? 'Simpan Perubahan' : 'Tambah Member'}
          </button>
          {editing && (
            <button className="rounded-lg bg-neutral-200 px-3 py-2 text-sm font-semibold"
              onClick={() => { setEditing(null); setForm(emptyForm()); setError('') }}>Batal ubah</button>
          )}
          {form.has_schedule && (
            <span className="text-xs text-neutral-500">
              Rutin tiap {HARI[form.day_of_week]} {jam(form.start_hour)}–{jam(form.end_hour)} di {fieldName(form.field_id || fields[0]?.id || 0)}.
            </span>
          )}
        </div>
      </section>

      <section className="rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm">
        <h3 className="mb-3 font-bold">Daftar Member ({members.length})</h3>
        {members.length === 0 ? (
          <p className="text-sm text-neutral-500">Belum ada member rutin. Tambahkan lewat form di atas.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead><tr className="border-b text-neutral-500">
                <th className="py-2 pr-2">Tim</th><th className="py-2 pr-2">Penanggung jawab</th>
                <th className="py-2 pr-2">Jadwal rutin</th><th className="py-2 pr-2">Masa aktif</th>
                <th className="py-2 pr-2">Status</th><th className="py-2">Aksi</th>
              </tr></thead>
              <tbody>
                {members.map((m) => {
                  const st = statusMember(m)
                  return (
                    <tr key={m.id} className={`border-b border-neutral-100 ${editing?.id === m.id ? 'bg-emerald-50' : ''}`}>
                      <td className="py-2 pr-2">
                        <strong>{m.team_name}</strong>
                        {m.tier && <span className="ml-2 rounded-full bg-sky-100 px-2 py-0.5 text-xs font-semibold text-sky-900">{m.tier}</span>}
                      </td>
                      <td className="py-2 pr-2">{m.customer.name}<br /><span className="text-xs text-neutral-500">{m.customer.phone_wa}</span></td>
                      <td className="py-2 pr-2">
                        {m.schedules.length === 0 ? <span className="text-neutral-500">—</span> : m.schedules.map((s) => (
                          <div key={s.id}>{HARI[s.day_of_week]} {jam(s.start_hour)}–{jam(s.end_hour)} · {fieldName(s.field_id)}</div>
                        ))}
                      </td>
                      <td className="py-2 pr-2">{m.active_from} s.d. {m.active_until}</td>
                      <td className="py-2 pr-2"><span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${st.className}`}>{st.label}</span></td>
                      <td className="py-2">
                        <div className="flex gap-1">
                          <button className="flex items-center gap-1 rounded-lg bg-sky-700 px-2 py-1 text-xs font-semibold text-white"
                            onClick={() => startEdit(m)}><Pencil size={12} /> Ubah</button>
                          <button className="flex items-center gap-1 rounded-lg bg-red-100 px-2 py-1 text-xs font-semibold text-red-800"
                            onClick={() => { if (window.confirm(`Hapus member ${m.team_name}? Jadwal rutinnya ikut terhapus dan slotnya bebas kembali.`)) remove.mutate(m.id) }}>
                            <Trash2 size={12} /> Hapus
                          </button>
                        </div>
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </div>
  )
}
