import { useEffect, useRef, useState, type ReactNode } from 'react'

/** Angka berjalan dari 0 ke target dengan easing; hormati prefers-reduced-motion. */
export function useCountUp(target: number, duration = 1000): number {
  const [value, setValue] = useState(0)
  const rafRef = useRef<number>(0)

  useEffect(() => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      setValue(target)
      return
    }
    const start = performance.now()
    const tick = (now: number) => {
      const t = Math.min(1, (now - start) / duration)
      const eased = 1 - Math.pow(1 - t, 3)
      setValue(Math.round(target * eased))
      if (t < 1) rafRef.current = requestAnimationFrame(tick)
    }
    rafRef.current = requestAnimationFrame(tick)
    return () => cancelAnimationFrame(rafRef.current)
  }, [target, duration])

  return value
}

export function CountUp({ value, format }: { value: number; format?: (n: number) => string }) {
  const current = useCountUp(value)
  return <>{format ? format(current) : current.toLocaleString('id-ID')}</>
}

/** Fade + naik saat elemen masuk viewport; delay untuk stagger antar elemen. */
export function Reveal({
  children,
  className = '',
  delay = 0,
}: {
  children: ReactNode
  className?: string
  delay?: number
}) {
  const ref = useRef<HTMLDivElement>(null)

  useEffect(() => {
    const el = ref.current
    if (!el) return
    const io = new IntersectionObserver(
      (entries) => {
        for (const entry of entries) {
          if (entry.isIntersecting) {
            el.classList.add('is-visible')
            io.disconnect()
          }
        }
      },
      { threshold: 0.12, rootMargin: '0px 0px -40px 0px' },
    )
    io.observe(el)
    return () => io.disconnect()
  }, [])

  return (
    <div ref={ref} className={`reveal ${className}`} style={{ transitionDelay: `${delay}ms` }}>
      {children}
    </div>
  )
}

/** Motif garis lapangan futsal: garis tengah, lingkaran, kotak penalti, busur sudut. */
export function PitchLines({ className = '' }: { className?: string }) {
  return (
    <svg
      className={className}
      viewBox="0 0 800 500"
      preserveAspectRatio="xMidYMid slice"
      fill="none"
      stroke="currentColor"
      strokeWidth="2"
      aria-hidden="true"
    >
      <rect x="24" y="24" width="752" height="452" />
      <line x1="400" y1="24" x2="400" y2="476" />
      <circle cx="400" cy="250" r="72" />
      <circle cx="400" cy="250" r="3" fill="currentColor" stroke="none" />
      {/* Kotak penalti kiri & kanan */}
      <rect x="24" y="150" width="110" height="200" />
      <rect x="666" y="150" width="110" height="200" />
      <path d="M134 205 A55 55 0 0 1 134 295" />
      <path d="M666 205 A55 55 0 0 0 666 295" />
      <circle cx="96" cy="250" r="3" fill="currentColor" stroke="none" />
      <circle cx="704" cy="250" r="3" fill="currentColor" stroke="none" />
      {/* Busur sudut */}
      <path d="M24 44 A20 20 0 0 0 44 24" />
      <path d="M756 24 A20 20 0 0 0 776 44" />
      <path d="M776 456 A20 20 0 0 0 756 476" />
      <path d="M44 476 A20 20 0 0 0 24 456" />
    </svg>
  )
}

/** Label seksi bernomor: "01 — Jadwal 7 Hari" dengan garis tegas. */
export function SectionLabel({
  no,
  title,
  dark = false,
  right,
}: {
  no: string
  title: string
  dark?: boolean
  right?: ReactNode
}) {
  return (
    <div className="mb-5 flex items-center gap-3">
      <span className={`font-mono text-sm font-bold ${dark ? 'text-lime' : 'text-moss'}`}>{no}</span>
      <h2
        className={`font-display text-xl font-extrabold uppercase tracking-wide sm:text-2xl ${dark ? 'text-paper' : 'text-ink'}`}
      >
        {title}
      </h2>
      <span className={`h-0.5 flex-1 ${dark ? 'bg-paper/25' : 'bg-ink'}`} aria-hidden="true" />
      {right}
    </div>
  )
}

/**
 * Input angka bulat yang ramah diketik:
 * - Menghapus isi sampai kosong tidak memunculkan angka 0 paksa.
 * - Angka di luar rentang dibatasi (clamp) setelah jeda mengetik (debounce)
 *   atau saat blur, dengan pesan kesalahan Bahasa Indonesia di bawah field.
 * - Nilai kosong dikirim sebagai null agar form induk bisa memvalidasi.
 */
export function NumberField({
  label,
  value,
  onChange,
  min,
  max,
  hint,
  debounceMs = 600,
}: {
  label: string
  value: number | null
  onChange: (value: number | null) => void
  min: number
  max: number
  hint?: string
  debounceMs?: number
}) {
  const [text, setText] = useState(value === null ? '' : String(value))
  const [focused, setFocused] = useState(false)
  const [error, setError] = useState('')
  const timer = useRef<number | undefined>(undefined)

  useEffect(() => {
    if (!focused) setText(value === null ? '' : String(value))
  }, [value, focused])

  useEffect(() => () => window.clearTimeout(timer.current), [])

  const clamp = (n: number) => Math.min(max, Math.max(min, n))

  function applyClamp(raw: string) {
    if (raw === '') {
      setError(`${label} wajib diisi.`)
      return
    }
    const parsed = parseInt(raw, 10)
    const clamped = clamp(parsed)
    if (clamped !== parsed) {
      setText(String(clamped))
      onChange(clamped)
    }
    setError('')
  }

  function scheduleClamp(raw: string) {
    window.clearTimeout(timer.current)
    timer.current = window.setTimeout(() => applyClamp(raw), debounceMs)
  }

  function handleChange(rawValue: string) {
    const digits = rawValue.replace(/\D/g, '').replace(/^0+(?=\d)/, '')
    setText(digits)
    if (digits === '') {
      onChange(null)
      setError('')
      scheduleClamp(digits)
      return
    }
    const parsed = parseInt(digits, 10)
    onChange(parsed)
    setError(
      parsed < min
        ? `${label} minimal ${min}.`
        : parsed > max
          ? `${label} maksimal ${max}.`
          : '',
    )
    scheduleClamp(digits)
  }

  return (
    <label className="flex flex-col gap-1">
      <span className="ak-label">{label}</span>
      <input
        type="text"
        inputMode="numeric"
        pattern="[0-9]*"
        autoComplete="off"
        className="ak-input"
        value={text}
        aria-invalid={error !== ''}
        onFocus={() => setFocused(true)}
        onBlur={() => {
          setFocused(false)
          window.clearTimeout(timer.current)
          applyClamp(text)
        }}
        onChange={(e) => handleChange(e.target.value)}
      />
      {error ? (
        <span className="text-xs font-semibold text-clay">{error}</span>
      ) : hint ? (
        <span className="text-xs text-ink/55">{hint}</span>
      ) : null}
    </label>
  )
}

/** Pesan kesalahan pasangan jam mulai/selesai dalam Bahasa Indonesia. */
export function hourPairError(start: number | null, end: number | null): string {
  if (start === null) return 'Jam mulai wajib diisi.'
  if (end === null) return 'Jam selesai wajib diisi.'
  if (end <= start) return 'Jam selesai harus setelah jam mulai.'
  return ''
}
