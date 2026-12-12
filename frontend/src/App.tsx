import { useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarDays, CheckCircle2, ClipboardList, Lock, LogOut, MessageCircle, Settings, ShieldCheck, Tags, Users, Wrench } from 'lucide-react'
import { api, jam, rupiah, type PublicBooking, type ScheduleDay } from './api'
import TarifView from './admin/TarifView'
import MemberView from './admin/MemberView'
import SettingsView from './admin/SettingsView'

const STATUS_LABEL: Record<string, string> = {
  available: 'Kosong', booked: 'Terisi', hold: 'Menunggu DP',
  member: 'Member rutin', maintenance: 'Maintenance', past: 'Lewat',
}
const STATUS_CLASS: Record<string, string> = {
  available: 'bg-emerald-100 text-emerald-900 border-emerald-300 hover:bg-emerald-200 cursor-pointer',
  booked: 'bg-red-100 text-red-900 border-red-300',
  hold: 'bg-amber-100 text-amber-900 border-amber-300',
  member: 'bg-sky-100 text-sky-900 border-sky-300',
  maintenance: 'bg-neutral-200 text-neutral-600 border-neutral-300',
  past: 'bg-neutral-100 text-neutral-400 border-neutral-200',
}
const BOOKING_STATUS_LABEL: Record<string, string> = {
  hold: 'Menunggu DP', confirmed: 'Terkonfirmasi', cancelled: 'Batal',
  expired: 'Kedaluwarsa', completed: 'Selesai', no_show: 'Tidak hadir',
}

function PublicView() {
  const queryClient = useQueryClient()
  const venueQuery = useQuery({ queryKey: ['venue'], queryFn: api.venue })
  const [fieldId, setFieldId] = useState<number | null>(null)
  const activeFieldId = fieldId ?? venueQuery.data?.fields[0]?.id ?? null
  const scheduleQuery = useQuery({
    queryKey: ['schedule', activeFieldId],
    queryFn: () => api.schedule(activeFieldId!),
    enabled: activeFieldId !== null,
  })
  const [selected, setSelected] = useState<{ date: string; hours: number[] }>({ date: '', hours: [] })
  const [name, setName] = useState('')
  const [wa, setWa] = useState('')
  const [result, setResult] = useState<{ booking: PublicBooking; whatsapp_url: string } | null>(null)
  const [error, setError] = useState('')

  const days: ScheduleDay[] = scheduleQuery.data?.days ?? []
  const selectedDay = days.find((d) => d.date === selected.date)
  const total = useMemo(() => {
    if (!selectedDay) return 0
    return selected.hours.reduce((sum, h) => sum + (selectedDay.slots.find((s) => s.hour === h)?.price ?? 0), 0)
  }, [selected, selectedDay])
  const dp = venueQuery.data ? Math.min(total, Math.ceil((total * venueQuery.data.venue.dp_percent) / 100)) : 0

  function toggleHour(date: string, hour: number) {
    setResult(null); setError('')
    if (selected.date !== date) { setSelected({ date, hours: [hour] }); return }
    const hours = selected.hours.includes(hour)
      ? selected.hours.filter((h) => h !== hour)
      : [...selected.hours, hour].sort((a, b) => a - b)
    // Jaga jam tetap berurutan: bila ada celah, mulai ulang dari jam yang diklik
    const consecutive = hours.every((h, i) => i === 0 || h === hours[i - 1] + 1)
    setSelected({ date, hours: consecutive ? hours : [hour] })
  }

  const createBooking = useMutation({
    mutationFn: () => api.createBooking({
      field_id: activeFieldId!, customer_name: name, customer_wa: wa,
      date: selected.date, start_hour: selected.hours[0], end_hour: selected.hours[selected.hours.length - 1] + 1,
    }),
    onSuccess: (data) => {
      setResult(data); setSelected({ date: '', hours: [] })
      queryClient.invalidateQueries({ queryKey: ['schedule'] })
    },
    onError: (e: Error) => setError(e.message),
  })

  if (venueQuery.isLoading) return <p className="p-6">Memuat jadwal…</p>
  if (venueQuery.isError) return <p className="p-6 text-red-700">Gagal memuat data. Pastikan backend berjalan (php artisan serve).</p>
  const venue = venueQuery.data!.venue

  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
      <section className="rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm">
        <div className="mb-4 flex flex-wrap items-center gap-2">
          {venueQuery.data!.fields.map((f) => (
            <button key={f.id} onClick={() => { setFieldId(f.id); setSelected({ date: '', hours: [] }) }}
              className={`rounded-full px-4 py-2 text-sm font-semibold ${f.id === activeFieldId ? 'bg-emerald-700 text-white' : 'bg-neutral-100 text-neutral-700'}`}>
              {f.name}
            </button>
          ))}
        </div>
        <div className="mb-3 flex flex-wrap gap-3 text-xs">
          {Object.entries(STATUS_LABEL).map(([k, label]) => (
            <span key={k} className="flex items-center gap-1">
              <span className={`inline-block h-3 w-3 rounded border ${STATUS_CLASS[k]}`} /> {label}
            </span>
          ))}
        </div>
        <div className="space-y-4">
          {days.map((day) => (
            <div key={day.date}>
              <h3 className="mb-2 text-sm font-bold capitalize">{day.day_name}, {day.date} <span className="font-normal text-neutral-500">({day.day_type === 'weekend' ? 'akhir pekan' : 'hari kerja'})</span></h3>
              <div className="grid grid-cols-4 gap-1.5 sm:grid-cols-5">
                {day.slots.map((slot) => {
                  const isSelected = selected.date === day.date && selected.hours.includes(slot.hour)
                  return (
                    <button key={slot.hour} disabled={slot.status !== 'available'}
                      onClick={() => toggleHour(day.date, slot.hour)}
                      className={`rounded-lg border px-1 py-2 text-center text-xs ${isSelected ? 'border-emerald-800 bg-emerald-700 text-white' : STATUS_CLASS[slot.status]}`}>
                      <div className="font-bold">{jam(slot.hour)}</div>
                      <div>{slot.price ? `${slot.price / 1000}rb` : '-'}</div>
                    </button>
                  )
                })}
              </div>
            </div>
          ))}
        </div>
      </section>

      <aside className="h-fit rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm">
        <h2 className="mb-3 flex items-center gap-2 text-lg font-bold"><CalendarDays size={20} /> Booking Lapangan</h2>
        {result ? (
          <div className="space-y-3">
            <p className="flex items-center gap-2 font-semibold text-emerald-800"><CheckCircle2 size={18} /> Booking tercatat!</p>
            <div className="rounded-xl bg-emerald-50 p-3 text-sm">
              <p>Kode booking: <strong>{result.booking.code}</strong></p>
              <p>{result.booking.field.name} · {result.booking.date} · {jam(result.booking.start_hour)}–{jam(result.booking.end_hour)}</p>
              <p>Total {rupiah(result.booking.total_amount)} · DP {rupiah(result.booking.dp_amount)}</p>
              <p className="text-neutral-600">Slot ditahan {venue.hold_minutes} menit. {venue.payment_instructions}</p>
            </div>
            <a href={result.whatsapp_url} target="_blank" rel="noreferrer"
              className="flex items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 py-3 font-semibold text-white">
              <MessageCircle size={18} /> Kirim ke WhatsApp Admin
            </a>
          </div>
        ) : (
          <div className="space-y-3">
            <p className="text-sm text-neutral-600">Klik jam kosong (1–4 jam berurutan), lalu isi nama dan nomor WhatsApp.</p>
            {selected.hours.length > 0 && (
              <div className="rounded-xl bg-neutral-50 p-3 text-sm">
                <p><strong>{selected.date}</strong> · {jam(selected.hours[0])}–{jam(selected.hours[selected.hours.length - 1] + 1)}</p>
                <p>Total <strong>{rupiah(total)}</strong> · DP {venue.dp_percent}% = <strong>{rupiah(dp)}</strong></p>
              </div>
            )}
            <input value={name} onChange={(e) => setName(e.target.value)} placeholder="Nama pemesan"
              className="w-full rounded-xl border border-neutral-300 px-3 py-2.5 text-sm" />
            <input value={wa} onChange={(e) => setWa(e.target.value)} placeholder="Nomor WhatsApp (08…)"
              className="w-full rounded-xl border border-neutral-300 px-3 py-2.5 text-sm" />
            {error && <p className="rounded-lg bg-red-50 p-2 text-sm text-red-700">{error}</p>}
            <button disabled={selected.hours.length === 0 || !name || !wa || createBooking.isPending}
              onClick={() => createBooking.mutate()}
              className="w-full rounded-xl bg-emerald-700 px-4 py-3 font-semibold text-white disabled:opacity-40">
              {createBooking.isPending ? 'Memproses…' : 'Booking Sekarang'}
            </button>
          </div>
        )}
      </aside>
    </div>
  )
}

type AdminTab = 'booking' | 'tarif' | 'member' | 'pengaturan'

function AdminView({ onLogout }: { onLogout: () => void }) {
  const [adminTab, setAdminTab] = useState<AdminTab>('booking')
  const queryClient = useQueryClient()
  const bookingsQuery = useQuery({ queryKey: ['admin-bookings'], queryFn: () => api.adminBookings() })
  const reportQuery = useQuery({ queryKey: ['report'], queryFn: () => api.report() })
  const venueQuery = useQuery({ queryKey: ['venue'], queryFn: api.venue })
  const [error, setError] = useState('')
  const [blockForm, setBlockForm] = useState({ field_id: 0, date: '', start_hour: 8, end_hour: 10 })
  const [manualForm, setManualForm] = useState({ field_id: 0, customer_name: '', customer_wa: '', date: '', start_hour: 19, end_hour: 21 })

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['admin-bookings'] })
    queryClient.invalidateQueries({ queryKey: ['report'] })
    queryClient.invalidateQueries({ queryKey: ['schedule'] })
  }
  const act = useMutation({
    mutationFn: (fn: () => Promise<unknown>) => fn(),
    onSuccess: () => { setError(''); invalidate() },
    onError: (e: Error) => setError(e.message),
  })
  const report = reportQuery.data
  const fields = venueQuery.data?.fields ?? []

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <h2 className="flex items-center gap-2 text-lg font-bold"><ShieldCheck size={20} /> Panel Admin</h2>
        <button onClick={onLogout} className="flex items-center gap-1 rounded-lg bg-neutral-200 px-3 py-2 text-sm font-semibold"><LogOut size={16} /> Keluar</button>
      </div>
      <nav className="flex flex-wrap gap-2">
        {([
          ['booking', 'Booking & Laporan', ClipboardList],
          ['tarif', 'Kelola Tarif', Tags],
          ['member', 'Kelola Member', Users],
          ['pengaturan', 'Pengaturan Venue', Settings],
        ] as const).map(([key, label, Icon]) => (
          <button key={key} onClick={() => setAdminTab(key)}
            className={`flex items-center gap-1.5 rounded-full px-4 py-2 text-sm font-semibold ${adminTab === key ? 'bg-emerald-700 text-white' : 'bg-white text-neutral-700 border border-neutral-300'}`}>
            <Icon size={15} /> {label}
          </button>
        ))}
      </nav>

      {adminTab === 'tarif' && <TarifView />}
      {adminTab === 'member' && <MemberView />}
      {adminTab === 'pengaturan' && <SettingsView />}

      {adminTab === 'booking' && (<>
      {error && <p className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{error}</p>}

      {report && (
        <section className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          {[
            ['Pendapatan (bulan ini)', rupiah(report.revenue)],
            ['Booking aktif', String(report.bookings_count)],
            ['Okupansi', `${report.occupancy_percent}% (${report.booked_hours}/${report.capacity_hours} jam)`],
            ['Tunggakan', rupiah(report.arrears_total)],
          ].map(([label, value]) => (
            <div key={label} className="rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm">
              <p className="text-xs text-neutral-500">{label}</p>
              <p className="mt-1 text-lg font-bold">{value}</p>
            </div>
          ))}
          <div className="col-span-2 rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm lg:col-span-4">
            <p className="text-xs text-neutral-500">Jam terlaris: {report.peak_hours.map((p) => `${jam(p.hour)} (${p.bookings}x)`).join(' · ') || '-'}</p>
            {report.arrears.length > 0 && (
              <ul className="mt-2 space-y-1 text-sm">
                {report.arrears.map((a) => (
                  <li key={a.code} className="flex flex-wrap items-center justify-between gap-2">
                    <span>{a.code} · {a.customer} · {a.field} · {a.date}</span>
                    <span className="flex items-center gap-2">
                      <strong>{rupiah(a.outstanding_amount)}</strong>
                      <a className="text-emerald-700 underline" target="_blank" rel="noreferrer"
                        href={`https://wa.me/${a.phone_wa}?text=${encodeURIComponent(`Halo ${a.customer}, mengingatkan sisa pembayaran booking ${a.code} sebesar ${rupiah(a.outstanding_amount)}. Terima kasih.`)}`}>Tagih via WA</a>
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </div>
        </section>
      )}

      <section className="rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm">
        <h3 className="mb-3 flex items-center gap-2 font-bold"><ClipboardList size={18} /> Daftar Booking</h3>
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead><tr className="border-b text-neutral-500">
              <th className="py-2 pr-2">Kode</th><th className="py-2 pr-2">Pemesan</th><th className="py-2 pr-2">Jadwal</th>
              <th className="py-2 pr-2">Total / Terbayar</th><th className="py-2 pr-2">Status</th><th className="py-2">Aksi</th>
            </tr></thead>
            <tbody>
              {(bookingsQuery.data?.bookings ?? []).map((b) => (
                <tr key={b.id} className="border-b border-neutral-100">
                  <td className="py-2 pr-2 font-mono text-xs">{b.code}</td>
                  <td className="py-2 pr-2">{b.customer.name}<br /><span className="text-xs text-neutral-500">{b.customer.phone_wa}</span></td>
                  <td className="py-2 pr-2">{b.field.name}<br />{b.date} {jam(b.start_hour)}–{jam(b.end_hour)}</td>
                  <td className="py-2 pr-2">{rupiah(b.total_amount)}<br /><span className="text-xs text-neutral-500">terbayar {rupiah(b.paid_amount)}</span></td>
                  <td className="py-2 pr-2">{BOOKING_STATUS_LABEL[b.status] ?? b.status}</td>
                  <td className="py-2">
                    <div className="flex flex-wrap gap-1">
                      {b.status === 'hold' && (
                        <button className="rounded-lg bg-emerald-700 px-2 py-1 text-xs font-semibold text-white"
                          onClick={() => act.mutate(() => api.confirmDp(b.id))}>Konfirmasi DP</button>
                      )}
                      {b.outstanding_amount > 0 && ['hold', 'confirmed'].includes(b.status) && (
                        <button className="rounded-lg bg-sky-700 px-2 py-1 text-xs font-semibold text-white"
                          onClick={() => act.mutate(() => api.recordPayment(b.id, 'settlement', b.outstanding_amount))}>Lunasi</button>
                      )}
                      {!['cancelled', 'expired'].includes(b.status) && (
                        <button className="rounded-lg bg-red-100 px-2 py-1 text-xs font-semibold text-red-800"
                          onClick={() => act.mutate(() => api.cancelBooking(b.id))}>Batalkan</button>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      <div className="grid gap-6 lg:grid-cols-2">
        <section className="rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm">
          <h3 className="mb-3 flex items-center gap-2 font-bold"><Wrench size={18} /> Kunci Slot (Maintenance)</h3>
          <div className="grid grid-cols-2 gap-2 text-sm">
            <select className="rounded-lg border border-neutral-300 px-2 py-2" value={blockForm.field_id || fields[0]?.id || 0}
              onChange={(e) => setBlockForm({ ...blockForm, field_id: Number(e.target.value) })}>
              {fields.map((f) => <option key={f.id} value={f.id}>{f.name}</option>)}
            </select>
            <input type="date" className="rounded-lg border border-neutral-300 px-2 py-2" value={blockForm.date}
              onChange={(e) => setBlockForm({ ...blockForm, date: e.target.value })} />
            <input type="number" min={0} max={23} className="rounded-lg border border-neutral-300 px-2 py-2" value={blockForm.start_hour}
              onChange={(e) => setBlockForm({ ...blockForm, start_hour: Number(e.target.value) })} />
            <input type="number" min={1} max={24} className="rounded-lg border border-neutral-300 px-2 py-2" value={blockForm.end_hour}
              onChange={(e) => setBlockForm({ ...blockForm, end_hour: Number(e.target.value) })} />
          </div>
          <button className="mt-3 flex items-center gap-1 rounded-lg bg-neutral-800 px-3 py-2 text-sm font-semibold text-white"
            onClick={() => act.mutate(() => api.createBlock({ ...blockForm, field_id: blockForm.field_id || fields[0]?.id || 0, reason: 'maintenance' }))}>
            <Lock size={14} /> Kunci Slot
          </button>
        </section>

        <section className="rounded-2xl border border-neutral-200 bg-white p-4 shadow-sm">
          <h3 className="mb-3 font-bold">Booking Manual</h3>
          <div className="grid grid-cols-2 gap-2 text-sm">
            <select className="rounded-lg border border-neutral-300 px-2 py-2" value={manualForm.field_id || fields[0]?.id || 0}
              onChange={(e) => setManualForm({ ...manualForm, field_id: Number(e.target.value) })}>
              {fields.map((f) => <option key={f.id} value={f.id}>{f.name}</option>)}
            </select>
            <input type="date" className="rounded-lg border border-neutral-300 px-2 py-2" value={manualForm.date}
              onChange={(e) => setManualForm({ ...manualForm, date: e.target.value })} />
            <input placeholder="Nama pemesan" className="rounded-lg border border-neutral-300 px-2 py-2" value={manualForm.customer_name}
              onChange={(e) => setManualForm({ ...manualForm, customer_name: e.target.value })} />
            <input placeholder="WA (08…)" className="rounded-lg border border-neutral-300 px-2 py-2" value={manualForm.customer_wa}
              onChange={(e) => setManualForm({ ...manualForm, customer_wa: e.target.value })} />
            <input type="number" min={0} max={23} className="rounded-lg border border-neutral-300 px-2 py-2" value={manualForm.start_hour}
              onChange={(e) => setManualForm({ ...manualForm, start_hour: Number(e.target.value) })} />
            <input type="number" min={1} max={24} className="rounded-lg border border-neutral-300 px-2 py-2" value={manualForm.end_hour}
              onChange={(e) => setManualForm({ ...manualForm, end_hour: Number(e.target.value) })} />
          </div>
          <button className="mt-3 rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white"
            onClick={() => act.mutate(() => api.manualBooking({ ...manualForm, field_id: manualForm.field_id || fields[0]?.id || 0 }))}>
            Tambah Booking
          </button>
        </section>
      </div>
      </>)}
    </div>
  )
}

export default function App() {
  const [tab, setTab] = useState<'public' | 'admin'>('public')
  const [email, setEmail] = useState('admin@arenaku.test')
  const [password, setPassword] = useState('')
  const [loginError, setLoginError] = useState('')
  const queryClient = useQueryClient()
  const venueQuery = useQuery({ queryKey: ['venue'], queryFn: api.venue })
  // Sesi admin hidup di cookie httpOnly; status login dicek ke server.
  const meQuery = useQuery({ queryKey: ['me'], queryFn: api.me, retry: false })
  const adminUser = meQuery.data?.user ?? null

  const login = useMutation({
    mutationFn: () => api.login(email, password),
    onSuccess: () => { setLoginError(''); setPassword(''); queryClient.invalidateQueries({ queryKey: ['me'] }) },
    onError: (e: Error) => setLoginError(e.message),
  })
  const logout = useMutation({
    mutationFn: () => api.logout(),
    onSettled: () => { queryClient.clear() },
  })

  return (
    <div className="mx-auto max-w-6xl px-4 py-6">
      <header className="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-2xl font-extrabold text-emerald-900">{venueQuery.data?.venue.name ?? 'ArenaKu'}</h1>
          <p className="text-sm text-neutral-600">Jadwal lapangan real-time — pilih jam kosong, booking, lalu kirim bukti DP via WhatsApp.</p>
        </div>
        <nav className="flex gap-2">
          <button onClick={() => setTab('public')} className={`rounded-full px-4 py-2 text-sm font-semibold ${tab === 'public' ? 'bg-emerald-700 text-white' : 'bg-white text-neutral-700 border border-neutral-300'}`}>Jadwal & Booking</button>
          <button onClick={() => setTab('admin')} className={`rounded-full px-4 py-2 text-sm font-semibold ${tab === 'admin' ? 'bg-emerald-700 text-white' : 'bg-white text-neutral-700 border border-neutral-300'}`}>Admin</button>
        </nav>
      </header>

      {tab === 'public' && <PublicView />}
      {tab === 'admin' && (adminUser ? (
        <AdminView onLogout={() => logout.mutate()} />
      ) : meQuery.isLoading ? (
        <p className="py-10 text-center text-sm text-neutral-500">Memeriksa sesi…</p>
      ) : (
        <form className="mx-auto max-w-sm space-y-3 rounded-2xl border border-neutral-200 bg-white p-5 shadow-sm"
          onSubmit={(e) => { e.preventDefault(); login.mutate() }}>
          <h2 className="text-lg font-bold">Masuk Admin</h2>
          <input value={email} onChange={(e) => setEmail(e.target.value)} placeholder="Email" className="w-full rounded-xl border border-neutral-300 px-3 py-2.5 text-sm" />
          <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} placeholder="Kata sandi" className="w-full rounded-xl border border-neutral-300 px-3 py-2.5 text-sm" />
          {loginError && <p className="rounded-lg bg-red-50 p-2 text-sm text-red-700">{loginError}</p>}
          <button className="w-full rounded-xl bg-emerald-700 px-4 py-3 font-semibold text-white" disabled={login.isPending}>
            {login.isPending ? 'Memproses…' : 'Masuk'}
          </button>
          <p className="text-xs text-neutral-500">Demo lokal: admin@arenaku.test / password</p>
        </form>
      ))}

      <footer className="mt-8 text-center text-xs text-neutral-500">
        ArenaKu — sistem booking lapangan. Data demo; ganti nama venue, tarif, dan nomor WhatsApp lewat pengaturan admin.
      </footer>
    </div>
  )
}
