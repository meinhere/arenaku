import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  CalendarDays, ClipboardList, Lock, LogOut, MessageCircle, Settings,
  ShieldCheck, Tags, Users, Wrench,
} from 'lucide-react'
import { api, jam, rupiah } from '../api'
import { BOOKING_STATUS_CLASS, BOOKING_STATUS_LABEL } from '../shared'
import { CountUp, NumberField, Reveal, hourPairError } from '../ui'
import TarifView from './TarifView'
import MemberView from './MemberView'
import SettingsView from './SettingsView'

type AdminTab = 'booking' | 'tarif' | 'member' | 'pengaturan'

export default function AdminView({ onLogout }: { onLogout: () => void }) {
  const [adminTab, setAdminTab] = useState<AdminTab>('booking')
  const queryClient = useQueryClient()
  const bookingsQuery = useQuery({ queryKey: ['admin-bookings'], queryFn: () => api.adminBookings() })
  const reportQuery = useQuery({ queryKey: ['report'], queryFn: () => api.report() })
  const bootstrapQuery = useQuery({ queryKey: ['bootstrap'], queryFn: api.bootstrap })
  const [error, setError] = useState('')
  const [blockForm, setBlockForm] = useState<{ field_id: number; date: string; start_hour: number | null; end_hour: number | null }>({ field_id: 0, date: '', start_hour: 8, end_hour: 10 })
  const [manualForm, setManualForm] = useState<{ field_id: number; customer_name: string; customer_wa: string; date: string; start_hour: number | null; end_hour: number | null }>({ field_id: 0, customer_name: '', customer_wa: '', date: '', start_hour: 19, end_hour: 21 })

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['admin-bookings'] })
    queryClient.invalidateQueries({ queryKey: ['report'] })
    queryClient.invalidateQueries({ queryKey: ['schedule'] })
    queryClient.invalidateQueries({ queryKey: ['bootstrap'] })
  }
  const act = useMutation({
    mutationFn: (fn: () => Promise<unknown>) => fn(),
    onSuccess: () => { setError(''); invalidate() },
    onError: (e: Error) => setError(e.message),
  })
  const report = reportQuery.data
  const fields = bootstrapQuery.data?.fields ?? []

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="flex items-center gap-2 font-display text-2xl font-extrabold tracking-wide uppercase">
          <ShieldCheck size={24} className="text-moss" /> Panel Admin
        </h2>
        <button onClick={onLogout} className="ak-btn ak-btn-ghost ak-btn-sm">
          <LogOut size={15} /> Keluar
        </button>
      </div>
      <nav className="inline-flex flex-wrap overflow-hidden rounded-md border-2 border-ink bg-cream" aria-label="Menu admin">
        {([
          ['booking', 'Booking & Laporan', ClipboardList],
          ['tarif', 'Kelola Tarif', Tags],
          ['member', 'Kelola Member', Users],
          ['pengaturan', 'Pengaturan Venue', Settings],
        ] as const).map(([key, label, Icon]) => (
          <button
            key={key}
            onClick={() => setAdminTab(key)}
            aria-pressed={adminTab === key}
            className={`flex items-center gap-1.5 px-4 py-2.5 font-display text-sm font-bold tracking-wide uppercase transition-colors ${adminTab === key ? 'bg-ink text-lime' : 'text-ink hover:bg-sand'}`}
          >
            <Icon size={15} /> {label}
          </button>
        ))}
      </nav>

      {adminTab === 'tarif' && <TarifView />}
      {adminTab === 'member' && <MemberView />}
      {adminTab === 'pengaturan' && <SettingsView />}

      {adminTab === 'booking' && (<>
      {error && <p className="ak-alert-error">{error}</p>}

      {report && (
        <section className="space-y-3">
          <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <Reveal>
              <div className="ak-card h-full p-4">
                <p className="ak-label">Pendapatan bulan ini</p>
                <p className="mt-1.5 font-mono text-2xl font-bold"><CountUp value={report.revenue} format={(n) => rupiah(n)} /></p>
              </div>
            </Reveal>
            <Reveal delay={70}>
              <div className="ak-card h-full p-4">
                <p className="ak-label">Booking aktif</p>
                <p className="mt-1.5 font-mono text-2xl font-bold"><CountUp value={report.bookings_count} /></p>
              </div>
            </Reveal>
            <Reveal delay={140}>
              <div className="ak-card h-full p-4">
                <p className="ak-label">Okupansi</p>
                <p className="mt-1.5 font-mono text-2xl font-bold"><CountUp value={report.occupancy_percent} format={(n) => `${n}%`} /></p>
                <p className="font-mono text-xs text-ink/55">{report.booked_hours}/{report.capacity_hours} jam terisi</p>
              </div>
            </Reveal>
            <Reveal delay={210}>
              <div className="ak-card h-full p-4">
                <p className="ak-label">Tunggakan</p>
                <p className="mt-1.5 font-mono text-2xl font-bold text-clay"><CountUp value={report.arrears_total} format={(n) => rupiah(n)} /></p>
              </div>
            </Reveal>
          </div>
          <Reveal delay={120}>
            <div className="ak-card p-4">
              <p className="ak-label">Jam terlaris</p>
              <div className="mt-2 flex flex-wrap gap-1.5">
                {report.peak_hours.length > 0 ? report.peak_hours.map((p) => (
                  <span key={p.hour} className="rounded-sm border-[1.5px] border-ink bg-lime/30 px-2 py-1 font-mono text-xs font-bold">
                    {jam(p.hour)} · {p.bookings}×
                  </span>
                )) : <span className="font-mono text-sm text-ink/50">Belum ada data booking.</span>}
              </div>
              {report.arrears.length > 0 && (
                <ul className="mt-4 space-y-2 border-t border-dashed border-ink/30 pt-3">
                  {report.arrears.map((a) => (
                    <li key={a.code} className="flex flex-wrap items-center justify-between gap-2 text-sm">
                      <span className="font-mono text-xs">{a.code} · {a.customer} · {a.field} · {a.date}</span>
                      <span className="flex items-center gap-2">
                        <strong className="font-mono">{rupiah(a.outstanding_amount)}</strong>
                        <a className="ak-btn ak-btn-lime ak-btn-sm" target="_blank" rel="noreferrer"
                          href={`https://wa.me/${a.phone_wa}?text=${encodeURIComponent(`Halo ${a.customer}, mengingatkan sisa pembayaran booking ${a.code} sebesar ${rupiah(a.outstanding_amount)}. Terima kasih.`)}`}>
                          <MessageCircle size={13} /> Tagih via WA
                        </a>
                      </span>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </Reveal>
        </section>
      )}

      <Reveal>
        <section className="ak-card p-4 sm:p-5">
          <h3 className="mb-3 flex items-center gap-2 font-display text-lg font-extrabold tracking-wide uppercase"><ClipboardList size={19} className="text-moss" /> Daftar Booking</h3>
          <div className="overflow-x-auto">
            <table className="ak-table">
              <thead><tr>
                <th>Kode</th><th>Pemesan</th><th>Jadwal</th>
                <th>Total / Terbayar</th><th>Status</th><th>Aksi</th>
              </tr></thead>
              <tbody>
                {(bookingsQuery.data?.bookings ?? []).map((b) => (
                  <tr key={b.id}>
                    <td className="font-mono text-xs font-bold whitespace-nowrap">{b.code}</td>
                    <td>{b.customer.name}<br /><span className="font-mono text-xs text-ink/55">{b.customer.phone_wa}</span></td>
                    <td>{b.field.name}<br /><span className="font-mono text-xs">{b.date} {jam(b.start_hour)}–{jam(b.end_hour)}</span></td>
                    <td className="font-mono text-xs">{rupiah(b.total_amount)}<br /><span className="text-ink/55">terbayar {rupiah(b.paid_amount)}</span></td>
                    <td>
                      <span className={`inline-block rounded-sm border-[1.5px] px-2 py-0.5 text-xs font-bold whitespace-nowrap ${BOOKING_STATUS_CLASS[b.status] ?? 'border-ink/30 bg-sand'}`}>
                        {BOOKING_STATUS_LABEL[b.status] ?? b.status}
                      </span>
                    </td>
                    <td>
                      <div className="flex flex-wrap gap-1.5">
                        {b.status === 'hold' && (
                          <button className="ak-btn ak-btn-primary ak-btn-sm"
                            onClick={() => act.mutate(() => api.confirmDp(b.id))}>Konfirmasi DP</button>
                        )}
                        {b.outstanding_amount > 0 && ['hold', 'confirmed'].includes(b.status) && (
                          <button className="ak-btn ak-btn-teal ak-btn-sm"
                            onClick={() => act.mutate(() => api.recordPayment(b.id, 'settlement', b.outstanding_amount))}>Lunasi</button>
                        )}
                        {!['cancelled', 'expired'].includes(b.status) && (
                          <button className="ak-btn ak-btn-danger ak-btn-sm"
                            onClick={() => act.mutate(() => api.cancelBooking(b.id))}>Batalkan</button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
            {(bookingsQuery.data?.bookings ?? []).length === 0 && (
              <p className="py-4 text-sm text-ink/60">Belum ada booking tercatat.</p>
            )}
          </div>
        </section>
      </Reveal>

      <div className="grid gap-6 lg:grid-cols-2">
        <Reveal>
          <section className="ak-card h-full p-4 sm:p-5">
            <h3 className="mb-3 flex items-center gap-2 font-display text-lg font-extrabold tracking-wide uppercase"><Wrench size={18} className="text-moss" /> Kunci Slot (Maintenance)</h3>
            <div className="grid grid-cols-2 gap-2">
              <label className="flex flex-col gap-1">
                <span className="ak-label">Lapangan</span>
                <select className="ak-input" value={blockForm.field_id || fields[0]?.id || 0}
                  onChange={(e) => setBlockForm({ ...blockForm, field_id: Number(e.target.value) })}>
                  {fields.map((f) => <option key={f.id} value={f.id}>{f.name}</option>)}
                </select>
              </label>
              <label className="flex flex-col gap-1">
                <span className="ak-label">Tanggal</span>
                <input type="date" className="ak-input" value={blockForm.date}
                  onChange={(e) => setBlockForm({ ...blockForm, date: e.target.value })} />
              </label>
              <NumberField label="Jam mulai" value={blockForm.start_hour} onChange={(v) => setBlockForm({ ...blockForm, start_hour: v })} min={0} max={23} />
              <NumberField label="Jam selesai" value={blockForm.end_hour} onChange={(v) => setBlockForm({ ...blockForm, end_hour: v })} min={1} max={24} />
            </div>
            <button className="ak-btn ak-btn-ink mt-3"
              onClick={() => {
                if (!blockForm.date) { setError('Tanggal kunci slot wajib diisi.'); return }
                const pairError = hourPairError(blockForm.start_hour, blockForm.end_hour)
                if (pairError) { setError(pairError); return }
                setError('')
                act.mutate(() => api.createBlock({ field_id: blockForm.field_id || fields[0]?.id || 0, date: blockForm.date, start_hour: blockForm.start_hour!, end_hour: blockForm.end_hour!, reason: 'maintenance' }))
              }}>
              <Lock size={14} /> Kunci Slot
            </button>
          </section>
        </Reveal>

        <Reveal delay={80}>
          <section className="ak-card h-full p-4 sm:p-5">
            <h3 className="mb-3 flex items-center gap-2 font-display text-lg font-extrabold tracking-wide uppercase"><CalendarDays size={18} className="text-moss" /> Booking Manual</h3>
            <div className="grid grid-cols-2 gap-2">
              <label className="flex flex-col gap-1">
                <span className="ak-label">Lapangan</span>
                <select className="ak-input" value={manualForm.field_id || fields[0]?.id || 0}
                  onChange={(e) => setManualForm({ ...manualForm, field_id: Number(e.target.value) })}>
                  {fields.map((f) => <option key={f.id} value={f.id}>{f.name}</option>)}
                </select>
              </label>
              <label className="flex flex-col gap-1">
                <span className="ak-label">Tanggal</span>
                <input type="date" className="ak-input" value={manualForm.date}
                  onChange={(e) => setManualForm({ ...manualForm, date: e.target.value })} />
              </label>
              <label className="flex flex-col gap-1">
                <span className="ak-label">Nama pemesan</span>
                <input placeholder="cth. Rizky Pratama" className="ak-input" value={manualForm.customer_name}
                  onChange={(e) => setManualForm({ ...manualForm, customer_name: e.target.value })} />
              </label>
              <label className="flex flex-col gap-1">
                <span className="ak-label">WhatsApp</span>
                <input placeholder="08…" className="ak-input" value={manualForm.customer_wa}
                  onChange={(e) => setManualForm({ ...manualForm, customer_wa: e.target.value })} />
              </label>
              <NumberField label="Jam mulai" value={manualForm.start_hour} onChange={(v) => setManualForm({ ...manualForm, start_hour: v })} min={0} max={23} />
              <NumberField label="Jam selesai" value={manualForm.end_hour} onChange={(v) => setManualForm({ ...manualForm, end_hour: v })} min={1} max={24} />
            </div>
            <button className="ak-btn ak-btn-primary mt-3"
              onClick={() => {
                if (!manualForm.customer_name.trim()) { setError('Nama pemesan wajib diisi.'); return }
                if (!manualForm.customer_wa.trim()) { setError('Nomor WhatsApp pemesan wajib diisi.'); return }
                if (!manualForm.date) { setError('Tanggal booking wajib diisi.'); return }
                const pairError = hourPairError(manualForm.start_hour, manualForm.end_hour)
                if (pairError) { setError(pairError); return }
                setError('')
                act.mutate(() => api.manualBooking({ ...manualForm, start_hour: manualForm.start_hour!, end_hour: manualForm.end_hour!, field_id: manualForm.field_id || fields[0]?.id || 0 }))
              }}>
              Tambah Booking
            </button>
          </section>
        </Reveal>
      </div>
      </>)}
    </div>
  )
}
