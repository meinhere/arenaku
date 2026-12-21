import { Suspense, lazy, useEffect, useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  ArrowDown, BadgeCheck, CalendarDays, Check, CheckCircle2, Clock,
  MapPin, MessageCircle, RotateCcw, Search, ShieldCheck, Timer,
  TriangleAlert, Wallet, XCircle,
} from 'lucide-react'
import { api, jam, jedaRetrySabar, retrySabar, rupiah, type PublicBooking, type ScheduleDay, type VenueInfo } from './api'
import { heroImage } from './assets/hero'
import { BOOKING_STATUS_LABEL, STATUS_CLASS, STATUS_LABEL, formatTanggal } from './shared'
import { CountUp, PitchLines, Reveal, SectionLabel } from './ui'

// Panel admin dimuat terpisah: pengunjung publik tidak mengunduh kode admin.
const AdminView = lazy(() => import('./admin/AdminView'))

// Kerangka hero tampil seketika dari fallback ini; angka venue menyusul
// begitu data API tiba, tanpa menahan heading dan CTA.
const FALLBACK_VENUE: VenueInfo = {
  name: 'ArenaKu', address: null, whatsapp_admin: '',
  dp_percent: 50, hold_minutes: 60, payment_instructions: '',
}

/** Gambar bola dimuat malas: hanya dibutuhkan tiket sukses dan layar login. */
function useBallImage(active: boolean): string | null {
  const [src, setSrc] = useState<string | null>(null)
  useEffect(() => {
    if (!active || src) return
    let cancelled = false
    import('./assets/ball').then((m) => { if (!cancelled) setSrc(m.ballImage) })
    return () => { cancelled = true }
  }, [active, src])
  return src
}


function ScheduleSkeleton() {
  return (
    <div aria-hidden="true">
      {[0, 1].map((d) => (
        <div key={d} className="mb-8">
          <div className="skeleton mb-3 h-7 w-64 rounded-md" />
          <div className="grid grid-cols-3 gap-2 sm:grid-cols-5">
            {Array.from({ length: 15 }).map((_, i) => (
              <div key={i} className="skeleton h-14 rounded-md" />
            ))}
          </div>
        </div>
      ))}
    </div>
  )
}

const CEK_STATUS_BADGE: Record<string, string> = {
  hold: 'border-amber bg-amber/25 text-amber',
  confirmed: 'border-lime bg-lime/20 text-lime',
  lunas: 'border-lime bg-lime text-ink',
  cancelled: 'border-clay bg-clay/25 text-[#FF9D7A]',
  expired: 'border-paper/40 bg-paper/10 text-paper/60',
  completed: 'border-teal bg-teal/25 text-[#7FC4D4]',
  no_show: 'border-clay bg-clay/25 text-[#FF9D7A]',
}

function cekStatusMeta(b: PublicBooking): { key: string; label: string } {
  if (b.status === 'confirmed' && b.outstanding_amount === 0) return { key: 'lunas', label: 'Lunas' }
  return { key: b.status, label: BOOKING_STATUS_LABEL[b.status] ?? b.status }
}

const waktuFmt = new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: 'Asia/Jakarta' })

function CekBookingSection({ venue, prefill }: { venue: VenueInfo; prefill: { code: string; nonce: number } | null }) {
  const [code, setCode] = useState('')
  const [result, setResult] = useState<PublicBooking | null>(null)
  const [error, setError] = useState('')

  const lookup = useMutation({
    mutationFn: (c: string) => api.lookupBooking(c),
    onSuccess: (data) => { setResult(data.booking); setError('') },
    onError: (e: Error & { status?: number }) => {
      setResult(null)
      if (e.status === 404) {
        setError('Kode booking tidak ditemukan. Periksa lagi kodenya — pastikan tanggal dan 8 karakter terakhirnya sudah benar.')
      } else if (e.status === 429) {
        setError('Terlalu sering mencoba. Tunggu sebentar, lalu coba lagi.')
      } else {
        setError('Pengecekan gagal. Coba lagi sebentar lagi, atau hubungi admin lewat WhatsApp.')
      }
    },
  })

  function runCheck(raw: string) {
    const normalized = raw.trim().toUpperCase().replace(/\s+/g, '')
    if (!/^ARK-\d{8}-[A-Z0-9]{8}$/.test(normalized)) {
      setResult(null)
      setError('Format kode belum tepat. Kode booking berbentuk ARK-YYYYMMDD-XXXXXXXX, contohnya ARK-20261215-2VH8FVPP.')
      return
    }
    setCode(normalized)
    lookup.mutate(normalized)
  }

  // Dari tiket sukses: kode terisi otomatis dan langsung dicek.
  useEffect(() => {
    if (prefill) runCheck(prefill.code)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [prefill?.nonce])

  const waDigits = venue.whatsapp_admin.replace(/\D/g, '')
  const meta = result ? cekStatusMeta(result) : null
  const holdPast = result?.status === 'hold' && result.hold_expires_at !== null && new Date(result.hold_expires_at).getTime() < Date.now()

  function waUrl(b: PublicBooking): string {
    const jadwal = `${formatTanggal(b.date)}, ${jam(b.start_hour)}–${jam(b.end_hour)} WIB`
    const msg = b.status === 'hold'
      ? `Halo admin ${venue.name}, saya ${b.customer.name} mau konfirmasi DP booking ${b.code} (${b.field.name}, ${jadwal}). Bukti transfer saya kirim di sini ya.`
      : `Halo admin ${venue.name}, saya ${b.customer.name} mau tanya booking ${b.code} (${b.field.name}, ${jadwal}). Sisa tagihan saya ${rupiah(b.outstanding_amount)}. Terima kasih.`
    return `https://wa.me/${waDigits}?text=${encodeURIComponent(msg)}`
  }

  return (
    <section id="cek-booking" className="mt-14 scroll-mt-20">
      <Reveal>
        <SectionLabel no="04" title="Cek Status Booking" />
      </Reveal>
      <div className="grid items-start gap-8 lg:grid-cols-[1fr_380px]">
        <Reveal>
          <div>
            <p className="max-w-xl text-sm leading-relaxed text-ink/75">
              Sudah booking dan mau tahu statusnya? Masukkan kode booking dari tiketmu — status DP,
              jadwal, dan sisa tagihan langsung tampil, tanpa perlu menunggu balasan chat.
            </p>
            <form
              className="ak-card mt-5 max-w-xl p-5"
              onSubmit={(e) => { e.preventDefault(); runCheck(code) }}
            >
              <label className="block">
                <span className="ak-label mb-1.5 block">Kode booking</span>
                <input
                  value={code}
                  onChange={(e) => setCode(e.target.value.toUpperCase())}
                  placeholder="ARK-YYYYMMDD-XXXXXXXX"
                  autoComplete="off"
                  autoCapitalize="characters"
                  spellCheck={false}
                  className="ak-input font-mono text-base font-bold tracking-wider uppercase"
                  aria-describedby="cek-booking-hint"
                />
              </label>
              <p id="cek-booking-hint" className="mt-2 font-mono text-[11px] leading-relaxed text-ink/55">
                Kode ada di tiket booking setelah kamu menekan Booking Sekarang, dan di pesan WhatsApp yang terkirim ke admin.
              </p>
              {error && <p className="ak-alert-error mt-3" role="alert">{error}</p>}
              <button type="submit" disabled={lookup.isPending || code.trim() === ''} className="ak-btn ak-btn-ink mt-4 w-full py-3 font-display tracking-wide uppercase">
                <Search size={16} /> {lookup.isPending ? 'Mengecek…' : 'Cek Status'}
              </button>
            </form>
          </div>
        </Reveal>

        <Reveal delay={100}>
          <div className="overflow-hidden rounded-lg border-2 border-ink bg-pine text-paper shadow-[6px_6px_0_#0B1512]" aria-live="polite">
            <div className="flex items-center justify-between bg-ink px-5 py-3">
              <span className="font-display text-base font-extrabold tracking-widest uppercase">Status Booking</span>
              <span className="font-mono text-sm font-bold text-lime">04</span>
            </div>
            <div className="p-5">
              {result && meta ? (
                <div className="animate-rise space-y-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                      <p className="font-mono text-[10px] font-bold tracking-[0.2em] text-paper/60 uppercase">Kode booking</p>
                      <p className="font-mono text-xl font-bold tracking-wider text-lime">{result.code}</p>
                    </div>
                    <span className={`rounded-sm border-[1.5px] px-2.5 py-1 font-mono text-xs font-bold tracking-wider uppercase ${CEK_STATUS_BADGE[meta.key] ?? CEK_STATUS_BADGE.expired}`}>
                      {meta.label}
                    </span>
                  </div>
                  <div className="space-y-1.5 border-t border-dashed border-paper/40 pt-3 font-mono text-sm">
                    <p className="flex justify-between gap-3"><span className="text-paper/65">Pemesan</span><span className="text-right font-bold">{result.customer.name}</span></p>
                    <p className="flex justify-between gap-3"><span className="text-paper/65">WhatsApp</span><span className="font-bold">{result.customer.phone_wa_masked}</span></p>
                    <p className="flex justify-between gap-3"><span className="text-paper/65">Lapangan</span><span className="text-right font-bold">{result.field.name}</span></p>
                    <p className="flex justify-between gap-3"><span className="text-paper/65">Jadwal</span><span className="text-right font-bold">{formatTanggal(result.date)}<br />{jam(result.start_hour)}–{jam(result.end_hour)} WIB</span></p>
                    <div className="border-t border-dashed border-paper/40 pt-2">
                      <p className="flex justify-between"><span className="text-paper/65">Total</span><span className="font-bold">{rupiah(result.total_amount)}</span></p>
                      <p className="flex justify-between"><span className="text-paper/65">Sudah dibayar</span><span className="font-bold">{rupiah(result.paid_amount)}</span></p>
                      <p className="flex justify-between"><span className="text-paper/65">Sisa tagihan</span><span className={`text-lg font-bold ${result.outstanding_amount > 0 ? 'text-lime' : ''}`}>{rupiah(result.outstanding_amount)}</span></p>
                    </div>
                  </div>

                  {result.status === 'hold' && !holdPast && (
                    <>
                      <p className="flex items-start gap-2 text-sm leading-relaxed text-paper/85">
                        <Timer size={16} className="mt-0.5 shrink-0 text-amber" />
                        Slotmu ditahan sampai pukul {result.hold_expires_at ? waktuFmt.format(new Date(result.hold_expires_at)) : '—'} WIB.
                        Transfer DP {rupiah(result.dp_amount)} lalu kirim buktinya ke admin agar slot terkunci permanen.
                      </p>
                      <a href={waUrl(result)} target="_blank" rel="noreferrer" className="ak-btn ak-btn-lime w-full py-3 font-display tracking-wide uppercase">
                        <MessageCircle size={18} /> Kirim Bukti DP ke Admin
                      </a>
                    </>
                  )}
                  {result.status === 'hold' && holdPast && (
                    <>
                      <p className="flex items-start gap-2 text-sm leading-relaxed text-paper/85">
                        <TriangleAlert size={16} className="mt-0.5 shrink-0 text-amber" />
                        Masa tahan slot booking ini sudah lewat, jadi slotnya mungkin sudah dilepas untuk pelanggan lain.
                        Hubungi admin untuk memastikan, atau booking ulang jam yang masih kosong.
                      </p>
                      <a href={waUrl(result)} target="_blank" rel="noreferrer" className="ak-btn ak-btn-lime w-full py-3 font-display tracking-wide uppercase">
                        <MessageCircle size={18} /> Tanya Admin via WhatsApp
                      </a>
                    </>
                  )}
                  {result.status === 'confirmed' && result.outstanding_amount > 0 && (
                    <>
                      <p className="flex items-start gap-2 text-sm leading-relaxed text-paper/85">
                        <BadgeCheck size={16} className="mt-0.5 shrink-0 text-lime" />
                        DP-mu sudah diterima dan slot terkunci. Lunasi sisa {rupiah(result.outstanding_amount)} di venue sebelum main,
                        atau tanya admin bila mau transfer lebih dulu.
                      </p>
                      <a href={waUrl(result)} target="_blank" rel="noreferrer" className="ak-btn ak-btn-lime w-full py-3 font-display tracking-wide uppercase">
                        <MessageCircle size={18} /> Chat Admin via WhatsApp
                      </a>
                    </>
                  )}
                  {meta.key === 'lunas' && (
                    <p className="flex items-start gap-2 text-sm leading-relaxed text-paper/85">
                      <BadgeCheck size={16} className="mt-0.5 shrink-0 text-lime" />
                      Pembayaran lunas dan slot terkunci. Datang 10 menit sebelum jam main dan sebutkan kode bookingmu di meja admin.
                    </p>
                  )}
                  {(result.status === 'cancelled' || result.status === 'expired' || result.status === 'no_show') && (
                    <>
                      <p className="flex items-start gap-2 text-sm leading-relaxed text-paper/85">
                        <XCircle size={16} className="mt-0.5 shrink-0 text-[#FF9D7A]" />
                        Booking ini sudah tidak aktif. Silakan pilih jam kosong lain di jadwal untuk booking ulang.
                      </p>
                      <a href="#jadwal" className="ak-btn ak-btn-lime w-full py-3 font-display tracking-wide uppercase">
                        <CalendarDays size={18} /> Lihat Jadwal & Booking Lagi
                      </a>
                    </>
                  )}
                  {result.status === 'completed' && (
                    <p className="flex items-start gap-2 text-sm leading-relaxed text-paper/85">
                      <CheckCircle2 size={16} className="mt-0.5 shrink-0 text-[#7FC4D4]" />
                      Booking ini sudah selesai dimainkan. Terima kasih sudah main di {venue.name} — sampai jumpa di jadwal berikutnya.
                    </p>
                  )}
                </div>
              ) : (
                <div className="space-y-3 py-4 text-center">
                  <Search size={28} className="mx-auto text-paper/40" />
                  <p className="font-mono text-sm leading-relaxed text-paper/60">
                    Hasil cek akan tampil di sini.<br />Masukkan kode bookingmu di formulir, lalu tekan Cek Status.
                  </p>
                </div>
              )}
            </div>
          </div>
        </Reveal>
      </div>
    </section>
  )
}

function PublicView() {
  const queryClient = useQueryClient()
  // Satu request bootstrap membawa venue, lapangan, dan jadwal lapangan
  // pertama. Request /schedule terpisah hanya untuk ganti lapangan.
  const bootstrapQuery = useQuery({ queryKey: ['bootstrap'], queryFn: api.bootstrap, retry: retrySabar, retryDelay: jedaRetrySabar })
  const [fieldId, setFieldId] = useState<number | null>(null)
  const activeFieldId = fieldId ?? bootstrapQuery.data?.fields[0]?.id ?? null
  const scheduleQuery = useQuery({
    queryKey: ['schedule', activeFieldId],
    queryFn: () => api.schedule(activeFieldId!),
    enabled: fieldId !== null && activeFieldId !== null,
    retry: retrySabar,
    retryDelay: jedaRetrySabar,
  })
  const [selected, setSelected] = useState<{ date: string; hours: number[] }>({ date: '', hours: [] })
  const [name, setName] = useState('')
  const [wa, setWa] = useState('')
  const [result, setResult] = useState<{ booking: PublicBooking; whatsapp_url: string } | null>(null)
  const [error, setError] = useState('')
  const [cekPrefill, setCekPrefill] = useState<{ code: string; nonce: number } | null>(null)

  function goCekBooking(code: string) {
    setCekPrefill({ code, nonce: Date.now() })
    document.getElementById('cek-booking')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }

  const days: ScheduleDay[] = fieldId === null
    ? (bootstrapQuery.data?.schedule?.days ?? [])
    : (scheduleQuery.data?.days ?? [])
  const selectedDay = days.find((d) => d.date === selected.date)
  const total = useMemo(() => {
    if (!selectedDay) return 0
    return selected.hours.reduce((sum, h) => sum + (selectedDay.slots.find((s) => s.hour === h)?.price ?? 0), 0)
  }, [selected, selectedDay])
  const dp = bootstrapQuery.data ? Math.min(total, Math.ceil((total * bootstrapQuery.data.venue.dp_percent) / 100)) : 0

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
      queryClient.invalidateQueries({ queryKey: ['bootstrap'] })
    },
    onError: (e: Error) => setError(e.message),
  })

  // Hero dan kerangka halaman tampil seketika; data venue dan jadwal
  // menyusul tanpa menahan heading, CTA, dan struktur halaman.
  const venue = bootstrapQuery.data?.venue ?? FALLBACK_VENUE
  const fields = bootstrapQuery.data?.fields ?? []
  const venueReady = bootstrapQuery.data !== undefined
  const schedulePending = bootstrapQuery.isPending || (fieldId !== null && scheduleQuery.isPending)
  const [waking, setWaking] = useState(false)
  const [wasPending, setWasPending] = useState(schedulePending)
  if (schedulePending !== wasPending) {
    setWasPending(schedulePending)
    if (!schedulePending) setWaking(false)
  }
  useEffect(() => {
    if (!schedulePending) return
    const t = window.setTimeout(() => setWaking(true), 3000)
    return () => window.clearTimeout(t)
  }, [schedulePending])
  const ballSrc = useBallImage(result !== null)
  const activeField = fields.find((f) => f.id === activeFieldId)
  const emptyToday = days[0]?.slots.filter((s) => s.status === 'available').length ?? 0
  const minPrice = Math.min(...fields.flatMap((f) => f.price_rules.map((r) => r.price_per_hour)))
  const openHour = days[0]?.open_hour
  const closeHour = days[0]?.close_hour

  const marqueeItems = [
    { icon: MapPin, text: venue.address ?? 'Alamat venue menyusul' },
    { icon: Clock, text: openHour !== undefined ? `Buka setiap hari ${jam(openHour)}–${jam(closeHour ?? 23)} WIB` : 'Buka setiap hari' },
    { icon: Wallet, text: venueReady ? `DP ${venue.dp_percent}% untuk mengunci slot` : 'DP untuk mengunci slot' },
    { icon: Timer, text: venueReady ? `Slot ditahan ${venue.hold_minutes} menit menunggu DP` : 'Slot ditahan menunggu DP' },
    { icon: MessageCircle, text: 'Konfirmasi cepat lewat WhatsApp admin' },
    { icon: CalendarDays, text: 'Jadwal 7 hari ke depan selalu diperbarui' },
  ]

  return (
    <>
      {/* ---------- HERO ---------- */}
      <section className="relative overflow-hidden bg-ink text-paper">
        <img src={heroImage} alt="" width={1600} height={1066} fetchPriority="high" decoding="async" className="absolute inset-0 h-full w-full object-cover" />
        <div className="absolute inset-0 bg-gradient-to-r from-ink via-ink/85 to-ink/30" aria-hidden="true" />
        <PitchLines className="absolute inset-0 h-full w-full text-paper/15" />
        <div className="relative mx-auto max-w-6xl px-4 py-14 sm:py-20">
          <p className="animate-rise font-mono text-xs font-bold tracking-[0.25em] text-lime uppercase">
            Booking Lapangan Futsal
          </p>
          <h1 className="animate-rise mt-3 max-w-3xl font-display text-5xl leading-[0.95] font-black tracking-tight uppercase sm:text-7xl" style={{ animationDelay: '80ms' }}>
            {venue.name}
          </h1>
          <p className="animate-rise mt-4 max-w-xl text-base leading-relaxed text-paper/85 sm:text-lg" style={{ animationDelay: '160ms' }}>
            Jadwal di halaman ini sama persis dengan catatan admin. Pilih jam kosong, kunci dengan DP,
            selesai — tanpa bolak-balik tanya &ldquo;jam segini masih kosong?&rdquo;
          </p>

          <dl className="animate-rise mt-10 flex flex-wrap gap-x-10 gap-y-6" style={{ animationDelay: '240ms' }}>
            <div className="border-l-2 border-lime pl-3">
              <dd className="font-mono text-3xl font-bold text-lime sm:text-4xl">
                {days.length > 0 ? <CountUp value={emptyToday} /> : <span className="skeleton inline-block h-9 w-16 rounded-md align-middle" aria-hidden="true" />}
              </dd>
              <dt className="mt-1 text-[11px] font-bold tracking-[0.14em] text-paper/70 uppercase">
                Slot kosong hari ini{activeField ? ` · ${activeField.name}` : ''}
              </dt>
            </div>
            <div className="border-l-2 border-lime pl-3">
              <dd className="font-mono text-3xl font-bold text-lime sm:text-4xl">
                {!venueReady ? <span className="skeleton inline-block h-9 w-24 rounded-md align-middle" aria-hidden="true" /> : Number.isFinite(minPrice) ? <CountUp value={minPrice} format={(n) => rupiah(n)} /> : '—'}
              </dd>
              <dt className="mt-1 text-[11px] font-bold tracking-[0.14em] text-paper/70 uppercase">Tarif mulai dari / jam</dt>
            </div>
            <div className="border-l-2 border-lime pl-3">
              <dd className="font-mono text-3xl font-bold text-lime sm:text-4xl">
                {venueReady ? <CountUp value={venue.dp_percent} format={(n) => `${n}%`} /> : <span className="skeleton inline-block h-9 w-16 rounded-md align-middle" aria-hidden="true" />}
              </dd>
              <dt className="mt-1 text-[11px] font-bold tracking-[0.14em] text-paper/70 uppercase">DP untuk kunci slot</dt>
            </div>
          </dl>

          <a href="#jadwal" className="ak-btn ak-btn-lime animate-rise mt-10 font-display tracking-wide uppercase" style={{ animationDelay: '320ms' }}>
            Lihat jadwal & booking <ArrowDown size={16} />
          </a>
        </div>
      </section>

      {/* ---------- MARQUEE INFO ---------- */}
      <div className="overflow-hidden border-y-2 border-ink bg-lime py-2.5 text-ink" aria-label="Info venue">
        <div className="marquee-track">
          {[0, 1].map((copy) => (
            <div key={copy} className="flex shrink-0 items-center" aria-hidden={copy === 1}>
              {marqueeItems.map(({ icon: Icon, text }) => (
                <span key={text} className="flex items-center gap-2 px-6 font-mono text-xs font-bold tracking-wide whitespace-nowrap uppercase">
                  <Icon size={15} strokeWidth={2.5} /> {text}
                  <span className="ml-4 inline-block h-1.5 w-1.5 rotate-45 bg-ink" aria-hidden="true" />
                </span>
              ))}
            </div>
          ))}
        </div>
      </div>

      {/* ---------- JADWAL + TIKET ---------- */}
      <div className="mx-auto max-w-6xl px-4 py-10">
        <div className="grid items-start gap-8 lg:grid-cols-[1fr_380px]">
          <section id="jadwal" className="scroll-mt-20">
            <SectionLabel no="01" title="Jadwal 7 Hari" />

            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
              <div className="inline-flex overflow-hidden rounded-md border-2 border-ink bg-cream" role="tablist" aria-label="Pilih lapangan">
                {fields.length === 0 && (
                  <>
                    <span className="skeleton m-2 h-9 w-32 rounded-sm" aria-hidden="true" />
                    <span className="skeleton m-2 h-9 w-32 rounded-sm" aria-hidden="true" />
                  </>
                )}
                {fields.map((f) => (
                  <button
                    key={f.id}
                    role="tab"
                    aria-selected={f.id === activeFieldId}
                    onClick={() => { setFieldId(f.id); setSelected({ date: '', hours: [] }) }}
                    className={`px-4 py-2.5 text-left transition-colors ${f.id === activeFieldId ? 'bg-ink text-lime' : 'text-ink hover:bg-sand'}`}
                  >
                    <span className="block font-display text-sm font-extrabold tracking-wide uppercase">{f.name}</span>
                    {f.surface && <span className={`block font-mono text-[10px] ${f.id === activeFieldId ? 'text-paper/70' : 'text-ink/55'}`}>{f.surface}</span>}
                  </button>
                ))}
              </div>
              <p className="font-mono text-xs text-ink/60">Klik 1–4 jam berurutan dalam satu hari.</p>
            </div>

            <div className="mb-6 flex flex-wrap gap-x-4 gap-y-2 text-xs font-semibold">
              {Object.entries(STATUS_LABEL).map(([k, label]) => (
                <span key={k} className="flex items-center gap-1.5">
                  <span className={`inline-block h-3.5 w-3.5 rounded-sm border-[1.5px] ${STATUS_CLASS[k]}`} aria-hidden="true" />
                  {label}
                </span>
              ))}
              <span className="flex items-center gap-1.5">
                <span className="flex h-3.5 w-3.5 items-center justify-center rounded-sm border-[1.5px] border-ink bg-lime" aria-hidden="true">
                  <Check size={10} strokeWidth={3.5} />
                </span>
                Pilihanmu
              </span>
            </div>

            {schedulePending ? (
              <div aria-busy="true">
                <ScheduleSkeleton />
                {waking && (
                  <p className="mt-2 flex items-center gap-2 font-mono text-xs text-ink/60" aria-live="polite">
                    <Timer size={14} className="shrink-0" /> Server sedang bangun, jadwal dimuat sebentar lagi…
                  </p>
                )}
              </div>
            ) : bootstrapQuery.isError ? (
              <div className="ak-card mx-auto max-w-md p-6 text-center">
                <TriangleAlert className="mx-auto mb-3 text-clay" size={36} />
                <h2 className="font-display text-xl font-extrabold uppercase">Jadwal belum bisa dimuat</h2>
                <p className="mt-2 text-sm text-ink/70">
                  Server booking sedang tidak terjangkau. Coba lagi sebentar lagi, atau hubungi admin venue lewat WhatsApp untuk cek jam kosong.
                </p>
                <button className="ak-btn ak-btn-lime mt-4" onClick={() => bootstrapQuery.refetch()}>
                  <RotateCcw size={16} /> Coba lagi
                </button>
              </div>
            ) : scheduleQuery.isError ? (
              <div className="ak-alert-error flex flex-wrap items-center justify-between gap-3">
                <span>Jadwal lapangan ini gagal dimuat.</span>
                <button className="ak-btn ak-btn-ghost ak-btn-sm" onClick={() => scheduleQuery.refetch()}>
                  <RotateCcw size={14} /> Muat ulang
                </button>
              </div>
            ) : (
              <div>
                {days.map((day, dayIdx) => (
                  <Reveal key={day.date} delay={Math.min(dayIdx * 60, 240)}>
                    <div className="mb-8">
                      <div className="sticky top-14 z-20 flex flex-wrap items-baseline gap-x-3 gap-y-1 border-b-2 border-ink bg-paper py-2.5">
                        <h3 className="font-display text-2xl font-extrabold tracking-wide uppercase">{day.day_name}</h3>
                        <span className="font-mono text-sm text-ink/60">{formatTanggal(day.date)}</span>
                        <span className={`ml-auto rounded-sm border-[1.5px] border-ink px-2 py-0.5 font-mono text-[10px] font-bold tracking-wider uppercase ${day.day_type === 'weekend' ? 'bg-amber text-ink' : 'bg-ink text-lime'}`}>
                          {day.day_type === 'weekend' ? 'Akhir pekan' : 'Hari kerja'}
                        </span>
                      </div>
                      <div className="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-5">
                        {day.slots.map((slot) => {
                          const isSelected = selected.date === day.date && selected.hours.includes(slot.hour)
                          return (
                            <button
                              key={slot.hour}
                              disabled={slot.status !== 'available'}
                              onClick={() => toggleHour(day.date, slot.hour)}
                              aria-pressed={isSelected}
                              aria-label={`${jam(slot.hour)}, ${STATUS_LABEL[slot.status] ?? slot.status}${slot.price ? `, ${rupiah(slot.price)}` : ''}`}
                              className={`relative rounded-md border-[1.5px] px-1 py-2.5 text-center transition-all duration-150 ${isSelected ? 'animate-slot-pop border-ink bg-lime text-ink shadow-[3px_3px_0_#0B1512]' : STATUS_CLASS[slot.status]}`}
                            >
                              {isSelected && (
                                <span className="absolute top-1 right-1 flex h-4 w-4 items-center justify-center rounded-sm bg-ink text-lime" aria-hidden="true">
                                  <Check size={11} strokeWidth={3.5} />
                                </span>
                              )}
                              <span className="block font-mono text-sm font-bold">{jam(slot.hour)}</span>
                              <span className="block font-mono text-[11px] opacity-75">{slot.price ? `${slot.price / 1000}rb` : '—'}</span>
                            </button>
                          )
                        })}
                      </div>
                    </div>
                  </Reveal>
                ))}
              </div>
            )}
          </section>

          {/* ---------- PANEL TIKET BOOKING ---------- */}
          <aside className="sticky top-[72px] overflow-hidden rounded-lg border-2 border-ink bg-pine text-paper shadow-[6px_6px_0_#0B1512]">
            <div className="flex items-center justify-between bg-ink px-5 py-3">
              <span className="font-display text-base font-extrabold tracking-widest uppercase">Tiket Booking</span>
              <span className="font-mono text-sm font-bold text-lime">02</span>
            </div>
            <div className="p-5">
              {result ? (
                <div className="animate-rise space-y-4">
                  {ballSrc && <img src={ballSrc} alt="Bola futsal di lapangan" width={1000} height={666} loading="lazy" decoding="async" className="h-28 w-full rounded-md border-2 border-paper/30 object-cover" />}
                  <p className="flex items-center gap-2 font-display text-lg font-extrabold tracking-wide text-lime uppercase">
                    <CheckCircle2 size={20} /> Booking tercatat
                  </p>
                  <div>
                    <p className="font-mono text-[10px] font-bold tracking-[0.2em] text-paper/60 uppercase">Kode booking</p>
                    <p className="font-mono text-2xl font-bold tracking-wider text-lime">{result.booking.code}</p>
                  </div>
                  <div className="space-y-1.5 border-t border-dashed border-paper/40 pt-3 font-mono text-sm">
                    <p>{result.booking.field.name} · {formatTanggal(result.booking.date)}</p>
                    <p>{jam(result.booking.start_hour)}–{jam(result.booking.end_hour)} WIB</p>
                    <p className="flex justify-between"><span className="text-paper/70">Total</span><span className="font-bold">{rupiah(result.booking.total_amount)}</span></p>
                    <p className="flex justify-between"><span className="text-paper/70">DP ({venue.dp_percent}%)</span><span className="font-bold text-lime">{rupiah(result.booking.dp_amount)}</span></p>
                  </div>
                  <p className="text-sm leading-relaxed text-paper/80">
                    Slotmu ditahan {venue.hold_minutes} menit. {venue.payment_instructions}
                  </p>
                  <a href={result.whatsapp_url} target="_blank" rel="noreferrer" className="ak-btn ak-btn-lime w-full py-3 font-display tracking-wide uppercase">
                    <MessageCircle size={18} /> Kirim ke WhatsApp Admin
                  </a>
                  <button
                    onClick={() => goCekBooking(result.booking.code)}
                    className="flex w-full items-center justify-center gap-2 rounded-md border-2 border-paper/60 px-4 py-2.5 font-display text-sm font-bold tracking-wide text-paper uppercase transition-colors hover:bg-paper/10"
                  >
                    <Search size={16} /> Cek status bookingmu
                  </button>
                  <p className="text-center font-mono text-[11px] text-paper/55">Sebutkan kode booking saat mengirim bukti DP.</p>
                </div>
              ) : (
                <div className="space-y-4">
                  <ol className="space-y-1.5 font-mono text-xs text-paper/75">
                    <li><span className="font-bold text-lime">1.</span> Klik jam kosong di jadwal</li>
                    <li><span className="font-bold text-lime">2.</span> Isi nama & nomor WhatsApp</li>
                    <li><span className="font-bold text-lime">3.</span> Kirim DP, slot langsung terkunci</li>
                  </ol>

                  <div className="rounded-md border border-paper/25 bg-ink/40 p-3.5">
                    {selected.hours.length > 0 ? (
                      <div className="space-y-1.5 font-mono text-sm">
                        <p className="flex justify-between"><span className="text-paper/65">Lapangan</span><span className="font-bold">{activeField?.name}</span></p>
                        <p className="flex justify-between"><span className="text-paper/65">Tanggal</span><span className="font-bold">{formatTanggal(selected.date)}</span></p>
                        <p className="flex justify-between"><span className="text-paper/65">Jam</span><span className="font-bold">{jam(selected.hours[0])}–{jam(selected.hours[selected.hours.length - 1] + 1)} WIB</span></p>
                        <div className="border-t border-dashed border-paper/40 pt-2">
                          <p className="flex justify-between"><span className="text-paper/65">Total</span><span className="text-lg font-bold">{rupiah(total)}</span></p>
                          <p className="flex justify-between"><span className="text-paper/65">DP {venue.dp_percent}%</span><span className="text-lg font-bold text-lime">{rupiah(dp)}</span></p>
                        </div>
                      </div>
                    ) : (
                      <p className="font-mono text-sm text-paper/65">Belum ada jam dipilih. Klik slot bertanda kosong di jadwal untuk mulai.</p>
                    )}
                  </div>

                  <label className="block">
                    <span className="mb-1.5 block font-mono text-[11px] font-bold tracking-[0.14em] text-lime uppercase">Nama pemesan</span>
                    <input value={name} onChange={(e) => setName(e.target.value)} placeholder="cth. Rizky Pratama" autoComplete="name" className="ak-input" />
                  </label>
                  <label className="block">
                    <span className="mb-1.5 block font-mono text-[11px] font-bold tracking-[0.14em] text-lime uppercase">Nomor WhatsApp</span>
                    <input value={wa} onChange={(e) => setWa(e.target.value)} placeholder="08…" inputMode="tel" autoComplete="tel" className="ak-input" />
                  </label>
                  {error && <p className="ak-alert-error">{error}</p>}
                  <button
                    disabled={selected.hours.length === 0 || !name || !wa || createBooking.isPending}
                    onClick={() => createBooking.mutate()}
                    className="ak-btn ak-btn-lime w-full py-3 font-display text-base tracking-wide uppercase"
                  >
                    {createBooking.isPending ? 'Memproses…' : 'Booking Sekarang'}
                  </button>
                  <p className="text-center font-mono text-[11px] leading-relaxed text-paper/55">
                    Setelah booking, slot ditahan {venueReady ? `${venue.hold_minutes} menit` : 'selama menunggu DP'}. Pelunasan bisa di venue sebelum main.
                  </p>
                  <p className="text-center font-mono text-[11px] text-paper/55">
                    Sudah booking?{' '}
                    <a href="#cek-booking" className="font-bold text-lime underline underline-offset-2">Cek status pakai kodemu</a>
                  </p>
                </div>
              )}
            </div>
          </aside>
        </div>

        {/* ---------- CARA BOOKING & KETENTUAN ---------- */}
        <section className="mt-14">
          <Reveal>
            <SectionLabel no="03" title="Cara Booking & Ketentuan" />
          </Reveal>
          <div className="grid gap-8 md:grid-cols-3">
            {[
              {
                no: '01',
                title: 'Pilih jam kosong',
                body: 'Satu booking maksimal 4 jam berurutan dalam satu hari. Slot member rutin dan slot maintenance terkunci otomatis, jadi yang kamu lihat kosong memang benar-benar kosong.',
              },
              {
                no: '02',
                title: 'Kunci dengan DP',
                body: venueReady
                  ? `Tekan Booking Sekarang, lalu transfer DP ${venue.dp_percent}% dan kirim buktinya lewat tombol WhatsApp. Slotmu ditahan ${venue.hold_minutes} menit selama menunggu DP; lewat dari itu slot dilepas lagi.`
                  : 'Tekan Booking Sekarang, lalu transfer DP dan kirim buktinya lewat tombol WhatsApp. Slotmu ditahan selama menunggu DP; lewat dari batasnya slot dilepas lagi.',
              },
              {
                no: '03',
                title: 'Datang & main',
                body: 'Admin mengonfirmasi DP-mu di WhatsApp. Datang 10 menit sebelum jam main, sebutkan kode booking di meja admin, dan lunasi sisanya sebelum atau sesudah main.',
              },
            ].map((step, i) => (
              <Reveal key={step.no} delay={i * 100}>
                <div className="border-t-2 border-ink pt-4">
                  <span className="font-mono text-4xl font-bold text-moss">{step.no}</span>
                  <h3 className="mt-2 font-display text-lg font-extrabold tracking-wide uppercase">{step.title}</h3>
                  <p className="mt-2 text-sm leading-relaxed text-ink/75">{step.body}</p>
                </div>
              </Reveal>
            ))}
          </div>
          <Reveal delay={150}>
            <p className="mt-8 border-l-4 border-clay bg-clay/10 px-4 py-3 text-sm font-semibold text-[#8F2F12]">
              Perlu membatalkan atau geser jadwal? Hubungi admin lewat WhatsApp sebelum jam mainmu — jangan sampai slot kosong terbuang percuma.
            </p>
          </Reveal>
        </section>

        {/* ---------- CEK STATUS BOOKING ---------- */}
        <CekBookingSection venue={venue} prefill={cekPrefill} />
      </div>
    </>
  )
}

export default function App() {
  const [tab, setTab] = useState<'public' | 'admin'>('public')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [loginError, setLoginError] = useState('')
  const queryClient = useQueryClient()
  const bootstrapQuery = useQuery({ queryKey: ['bootstrap'], queryFn: api.bootstrap, retry: retrySabar, retryDelay: jedaRetrySabar })
  // Sesi admin hidup di cookie httpOnly; status login hanya dicek saat
  // tab admin dibuka, agar pengunjung publik tidak memicu request 401.
  const meQuery = useQuery({ queryKey: ['me'], queryFn: api.me, retry: false, enabled: tab === 'admin' })
  const loginBallSrc = useBallImage(tab === 'admin')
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

  const venueName = bootstrapQuery.data?.venue.name ?? 'ArenaKu'
  const waDigits = (bootstrapQuery.data?.venue.whatsapp_admin ?? '').replace(/\D/g, '')

  return (
    <div className="grain min-h-screen font-sans text-ink">
      {/* ---------- TOPBAR ---------- */}
      <header className="sticky top-0 z-40 border-b-2 border-ink bg-ink text-paper">
        <div className="mx-auto flex h-14 max-w-6xl items-center justify-between gap-3 px-4">
          <button onClick={() => setTab('public')} className="flex min-w-0 items-center gap-2.5 text-left" aria-label="Ke halaman jadwal">
            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-sm bg-lime font-display text-lg font-black text-ink" aria-hidden="true">A</span>
            <span className="truncate font-display text-sm leading-none font-black tracking-wide uppercase min-[420px]:text-base sm:text-lg">
              {venueName}
              <span className="mt-0.5 hidden font-mono text-[9px] font-bold tracking-[0.22em] text-lime min-[420px]:block">Booking Lapangan Futsal</span>
            </span>
          </button>
          <nav className="inline-flex shrink-0 overflow-hidden rounded-md border border-paper/35" aria-label="Navigasi utama">
            <button
              onClick={() => setTab('public')}
              aria-pressed={tab === 'public'}
              aria-label="Jadwal dan booking"
              className={`flex items-center gap-1.5 px-2.5 py-2 font-display text-xs font-bold tracking-wide uppercase transition-colors sm:px-3.5 sm:text-sm ${tab === 'public' ? 'bg-lime text-ink' : 'text-paper/80 hover:text-paper'}`}
            >
              <CalendarDays size={15} /> <span className="hidden sm:inline">Jadwal & Booking</span><span className="hidden min-[420px]:inline sm:hidden">Jadwal</span>
            </button>
            <button
              onClick={() => {
                setTab('public')
                window.setTimeout(() => document.getElementById('cek-booking')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 80)
              }}
              aria-label="Cek status booking"
              className="flex items-center gap-1.5 px-2.5 py-2 font-display text-xs font-bold tracking-wide uppercase text-paper/80 transition-colors hover:text-paper sm:px-3.5 sm:text-sm"
            >
              <Search size={15} /> <span className="hidden min-[420px]:inline">Cek Booking</span>
            </button>
            <button
              onClick={() => setTab('admin')}
              aria-pressed={tab === 'admin'}
              aria-label="Admin"
              className={`flex items-center gap-1.5 px-2.5 py-2 font-display text-xs font-bold tracking-wide uppercase transition-colors sm:px-3.5 sm:text-sm ${tab === 'admin' ? 'bg-lime text-ink' : 'text-paper/80 hover:text-paper'}`}
            >
              <ShieldCheck size={15} /> <span className="hidden min-[420px]:inline">Admin</span>
            </button>
          </nav>
        </div>
      </header>

      <main>
        {tab === 'public' && <PublicView />}
        {tab === 'admin' && (
          <div className="mx-auto max-w-6xl px-4 py-8">
            {adminUser ? (
              <Suspense fallback={<p className="py-10 text-center font-mono text-sm text-ink/60">Memuat panel admin…</p>}>
                <AdminView onLogout={() => logout.mutate()} />
              </Suspense>
            ) : meQuery.isLoading ? (
              <p className="py-10 text-center font-mono text-sm text-ink/60">Memeriksa sesi…</p>
            ) : (
              <form
                className="ak-card animate-rise mx-auto grid max-w-3xl overflow-hidden md:grid-cols-2"
                onSubmit={(e) => { e.preventDefault(); login.mutate() }}
              >
                <div className="relative hidden min-h-72 md:block">
                  {loginBallSrc && <img src={loginBallSrc} alt="" width={1000} height={666} loading="lazy" decoding="async" className="absolute inset-0 h-full w-full object-cover" />}
                  <div className="absolute inset-0 bg-ink/45" aria-hidden="true" />
                  <PitchLines className="absolute inset-0 h-full w-full text-paper/25" />
                  <div className="absolute bottom-5 left-5 text-paper">
                    <p className="font-display text-3xl leading-none font-black tracking-wide uppercase">{venueName}</p>
                    <p className="mt-1 font-mono text-[10px] font-bold tracking-[0.22em] text-lime uppercase">Panel Admin</p>
                  </div>
                </div>
                <div className="space-y-3.5 p-6">
                  <h2 className="font-display text-2xl font-extrabold tracking-wide uppercase">Masuk Admin</h2>
                  <p className="text-sm text-ink/70">Kelola booking, tarif, member rutin, dan pengaturan venue dari satu panel.</p>
                  <label className="block">
                    <span className="ak-label mb-1.5 block">Email</span>
                    <input value={email} onChange={(e) => setEmail(e.target.value)} placeholder="Email admin" autoComplete="username" className="ak-input" />
                  </label>
                  <label className="block">
                    <span className="ak-label mb-1.5 block">Kata sandi</span>
                    <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} placeholder="Kata sandi" autoComplete="current-password" className="ak-input" />
                  </label>
                  {loginError && <p className="ak-alert-error">{loginError}</p>}
                  <button className="ak-btn ak-btn-ink w-full py-3 font-display tracking-wide uppercase" disabled={login.isPending}>
                    {login.isPending ? 'Memproses…' : 'Masuk'}
                  </button>
                </div>
              </form>
            )}
          </div>
        )}
      </main>

      {/* ---------- FOOTER ---------- */}
      <footer className="mt-4 border-t-2 border-ink bg-ink text-paper">
        <div className="mx-auto flex max-w-6xl flex-wrap items-start justify-between gap-6 px-4 py-8">
          <div>
            <p className="font-display text-xl font-black tracking-wide uppercase">{venueName}</p>
            {bootstrapQuery.data?.venue.address && (
              <p className="mt-1.5 flex items-center gap-1.5 text-sm text-paper/70">
                <MapPin size={14} className="text-lime" /> {bootstrapQuery.data.venue.address}
              </p>
            )}
            <p className="mt-1 font-mono text-xs text-paper/50">Jadwal real-time · DP via WhatsApp · Member rutin terkunci otomatis</p>
          </div>
          {waDigits && (
            <a href={`https://wa.me/${waDigits}`} target="_blank" rel="noreferrer" className="ak-btn ak-btn-lime">
              <MessageCircle size={16} /> Chat Admin
            </a>
          )}
        </div>
        <div className="border-t border-paper/15">
          <p className="mx-auto max-w-6xl px-4 py-3 font-mono text-[11px] text-paper/45">
            ArenaKu — sistem booking lapangan. Data demo; nama venue, tarif, dan nomor WhatsApp diganti lewat pengaturan admin.
          </p>
        </div>
      </footer>
    </div>
  )
}
