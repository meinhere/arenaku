import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, MessageCircle, Save, Settings } from 'lucide-react'
import { api, type VenueSettings } from '../api'
import { NumberField } from '../ui'

const inputClass = 'ak-input'

export default function SettingsView() {
  const queryClient = useQueryClient()
  const settingsQuery = useQuery({ queryKey: ['settings'], queryFn: () => api.settings() })
  const [form, setForm] = useState<VenueSettings | null>(null)
  const [dpPercent, setDpPercent] = useState<number | null>(null)
  const [holdMinutes, setHoldMinutes] = useState<number | null>(null)
  const [error, setError] = useState('')
  const [saved, setSaved] = useState(false)

  useEffect(() => {
    if (settingsQuery.data && form === null) {
      setForm(settingsQuery.data.settings)
      setDpPercent(settingsQuery.data.settings.dp_percent)
      setHoldMinutes(settingsQuery.data.settings.hold_minutes)
    }
  }, [settingsQuery.data, form])

  const save = useMutation({
    mutationFn: () => api.updateSettings({ ...form!, dp_percent: dpPercent!, hold_minutes: holdMinutes! }),
    onSuccess: (data) => {
      setError(''); setSaved(true)
      setForm(data.settings)
      setDpPercent(data.settings.dp_percent)
      setHoldMinutes(data.settings.hold_minutes)
      queryClient.invalidateQueries({ queryKey: ['settings'] })
      queryClient.invalidateQueries({ queryKey: ['bootstrap'] })
      queryClient.invalidateQueries({ queryKey: ['schedule'] })
    },
    onError: (e: Error) => { setSaved(false); setError(e.message) },
  })

  function submit() {
    if (!form) return
    setSaved(false)
    if (!form.name.trim()) { setError('Nama venue wajib diisi.'); return }
    if (!form.whatsapp_admin.trim()) { setError('Nomor WhatsApp admin wajib diisi.'); return }
    if (dpPercent === null || dpPercent < 0 || dpPercent > 100) {
      setError('Persen DP wajib diisi dengan angka 0–100.'); return
    }
    if (holdMinutes === null || holdMinutes < 5 || holdMinutes > 1440) {
      setError('Durasi tahan slot wajib diisi dengan angka 5–1440 menit.'); return
    }
    setError('')
    save.mutate()
  }

  if (settingsQuery.isLoading || !form) return <p className="text-sm">Memuat pengaturan…</p>
  if (settingsQuery.isError) return <p className="ak-alert-error">Gagal memuat pengaturan venue.</p>

  const waDigits = form.whatsapp_admin.replace(/\D/g, '')

  return (
    <div className="space-y-6">
      {error && <p className="ak-alert-error">{error}</p>}
      {saved && (
        <p className="ak-alert-ok flex items-center gap-2">
          <CheckCircle2 size={16} /> Pengaturan tersimpan dan sudah berlaku di halaman publik.
        </p>
      )}

      <section className="ak-card p-4 sm:p-5">
        <h3 className="mb-3 flex items-center gap-2 font-display text-lg font-extrabold tracking-wide uppercase"><Settings size={19} className="text-moss" /> Pengaturan Venue</h3>
        <div className="grid gap-3 text-sm lg:grid-cols-2">
          <label className="flex flex-col gap-1">
            <span className="ak-label">Nama venue</span>
            <input className={inputClass} value={form.name}
              onChange={(e) => setForm({ ...form, name: e.target.value })} />
          </label>
          <label className="flex flex-col gap-1">
            <span className="ak-label">Nomor WhatsApp admin</span>
            <input className={inputClass} placeholder="08… atau 628…" value={form.whatsapp_admin}
              onChange={(e) => setForm({ ...form, whatsapp_admin: e.target.value })} />
          </label>
          <label className="flex flex-col gap-1 lg:col-span-2">
            <span className="ak-label">Alamat</span>
            <input className={inputClass} placeholder="Alamat venue" value={form.address ?? ''}
              onChange={(e) => setForm({ ...form, address: e.target.value })} />
          </label>
          <NumberField label="Persen DP dari total (%)" value={dpPercent} onChange={setDpPercent} min={0} max={100} />
          <NumberField label="Durasi tahan slot menunggu DP (menit)" value={holdMinutes} onChange={setHoldMinutes} min={5} max={1440} />
          <label className="flex flex-col gap-1 lg:col-span-2">
            <span className="ak-label">Instruksi pembayaran (tampil setelah booking)</span>
            <textarea rows={3} className={inputClass} value={form.payment_instructions ?? ''}
              placeholder="cth. Transfer DP ke BCA 1234567890 a.n. ArenaKu, lalu kirim bukti pembayaran via WhatsApp."
              onChange={(e) => setForm({ ...form, payment_instructions: e.target.value })} />
          </label>
        </div>
        <div className="mt-4 flex flex-wrap items-center gap-3">
          <button className="ak-btn ak-btn-primary"
            disabled={save.isPending} onClick={submit}>
            <Save size={14} /> {save.isPending ? 'Menyimpan…' : 'Simpan Pengaturan'}
          </button>
          <span className="flex items-center gap-1.5 font-mono text-xs text-ink/55">
            <MessageCircle size={14} />
            Tombol WhatsApp di halaman publik mengarah ke wa.me/{waDigits || '…'}; DP dihitung {dpPercent ?? '…'}% dari total; slot ditahan {holdMinutes ?? '…'} menit.
          </span>
        </div>
      </section>
    </div>
  )
}
