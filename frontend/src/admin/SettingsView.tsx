import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, MessageCircle, Save, Settings } from 'lucide-react'
import { api, type VenueSettings } from '../api'

const inputClass = 'w-full rounded-xl border border-neutral-300 px-3 py-2.5 text-sm'

export default function SettingsView({ token }: { token: string }) {
  const queryClient = useQueryClient()
  const settingsQuery = useQuery({ queryKey: ['settings'], queryFn: () => api.settings(token) })
  const [form, setForm] = useState<VenueSettings | null>(null)
  const [error, setError] = useState('')
  const [saved, setSaved] = useState(false)

  useEffect(() => {
    if (settingsQuery.data && form === null) setForm(settingsQuery.data.settings)
  }, [settingsQuery.data, form])

  const save = useMutation({
    mutationFn: () => api.updateSettings(token, form!),
    onSuccess: (data) => {
      setError(''); setSaved(true)
      setForm(data.settings)
      queryClient.invalidateQueries({ queryKey: ['settings'] })
      queryClient.invalidateQueries({ queryKey: ['venue'] })
      queryClient.invalidateQueries({ queryKey: ['schedule'] })
    },
    onError: (e: Error) => { setSaved(false); setError(e.message) },
  })

  function submit() {
    if (!form) return
    setSaved(false)
    if (!form.name.trim()) { setError('Nama venue wajib diisi.'); return }
    if (!form.whatsapp_admin.trim()) { setError('Nomor WhatsApp admin wajib diisi.'); return }
    if (!Number.isInteger(form.dp_percent) || form.dp_percent < 0 || form.dp_percent > 100) {
      setError('Persen DP harus angka 0–100.'); return
    }
    if (!Number.isInteger(form.hold_minutes) || form.hold_minutes < 5 || form.hold_minutes > 1440) {
      setError('Durasi tahan slot harus 5–1440 menit.'); return
    }
    setError('')
    save.mutate()
  }

  if (settingsQuery.isLoading || !form) return <p className="text-sm">Memuat pengaturan…</p>
  if (settingsQuery.isError) return <p className="rounded-lg bg-red-50 p-3 text-sm text-red-700">Gagal memuat pengaturan venue.</p>

  const waDigits = form.whatsapp_admin.replace(/\D/g, '')

  return (
    <div className="space-y-6">
      {error && <p className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{error}</p>}
      {saved && (
        <p className="flex items-center gap-2 rounded-lg bg-emerald-50 p-3 text-sm font-semibold text-emerald-800">
          <CheckCircle2 size={16} /> Pengaturan tersimpan dan sudah berlaku di halaman publik.
        </p>
      )}

      <section className="rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm">
        <h3 className="mb-3 flex items-center gap-2 font-bold"><Settings size={18} /> Pengaturan Venue</h3>
        <div className="grid gap-3 text-sm lg:grid-cols-2">
          <label className="flex flex-col gap-1">
            <span className="text-xs text-neutral-500">Nama venue</span>
            <input className={inputClass} value={form.name}
              onChange={(e) => setForm({ ...form, name: e.target.value })} />
          </label>
          <label className="flex flex-col gap-1">
            <span className="text-xs text-neutral-500">Nomor WhatsApp admin</span>
            <input className={inputClass} placeholder="08… atau 628…" value={form.whatsapp_admin}
              onChange={(e) => setForm({ ...form, whatsapp_admin: e.target.value })} />
          </label>
          <label className="flex flex-col gap-1 lg:col-span-2">
            <span className="text-xs text-neutral-500">Alamat</span>
            <input className={inputClass} placeholder="Alamat venue" value={form.address ?? ''}
              onChange={(e) => setForm({ ...form, address: e.target.value })} />
          </label>
          <label className="flex flex-col gap-1">
            <span className="text-xs text-neutral-500">Persen DP dari total (%)</span>
            <input type="number" min={0} max={100} className={inputClass} value={form.dp_percent}
              onChange={(e) => setForm({ ...form, dp_percent: Number(e.target.value) })} />
          </label>
          <label className="flex flex-col gap-1">
            <span className="text-xs text-neutral-500">Durasi tahan slot menunggu DP (menit)</span>
            <input type="number" min={5} max={1440} step={5} className={inputClass} value={form.hold_minutes}
              onChange={(e) => setForm({ ...form, hold_minutes: Number(e.target.value) })} />
          </label>
          <label className="flex flex-col gap-1 lg:col-span-2">
            <span className="text-xs text-neutral-500">Instruksi pembayaran (tampil setelah booking)</span>
            <textarea rows={3} className={inputClass} value={form.payment_instructions ?? ''}
              placeholder="cth. Transfer DP ke BCA 1234567890 a.n. ArenaKu, lalu kirim bukti pembayaran via WhatsApp."
              onChange={(e) => setForm({ ...form, payment_instructions: e.target.value })} />
          </label>
        </div>
        <div className="mt-4 flex flex-wrap items-center gap-3">
          <button className="flex items-center gap-1 rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-40"
            disabled={save.isPending} onClick={submit}>
            <Save size={14} /> {save.isPending ? 'Menyimpan…' : 'Simpan Pengaturan'}
          </button>
          <span className="flex items-center gap-1 text-xs text-neutral-500">
            <MessageCircle size={14} />
            Tombol WhatsApp di halaman publik mengarah ke wa.me/{waDigits || '…'}; DP dihitung {form.dp_percent}% dari total; slot ditahan {form.hold_minutes} menit.
          </span>
        </div>
      </section>
    </div>
  )
}
