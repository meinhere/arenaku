// Klien API ArenaKu. URL backend diatur lewat VITE_API_URL (lihat .env.example).
//
// Autentikasi admin memakai cookie httpOnly dari server: JavaScript tidak pernah
// memegang token. Semua request mengirim credentials agar cookie ikut, plus
// header X-Requested-With sebagai perlindungan CSRF (diwajibkan backend untuk
// request mutasi yang terautentikasi via cookie).
const API_URL = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api'

export interface PriceRule { id: number; day_type: string; start_hour: number; end_hour: number; price_per_hour: number }
export interface FieldInfo { id: number; name: string; surface: string | null; price_rules: PriceRule[] }
export interface VenueInfo {
  name: string; address: string | null; whatsapp_admin: string
  dp_percent: number; hold_minutes: number; payment_instructions: string
}
export interface Slot { hour: number; status: string; price: number | null }
export interface ScheduleDay { date: string; day_name: string; day_type: string; open_hour: number; close_hour: number; slots: Slot[] }
export interface Booking {
  id: number; code: string; field: { id: number; name: string }
  customer: { name: string; phone_wa: string }
  date: string; start_hour: number; end_hour: number
  total_amount: number; dp_amount: number; paid_amount: number; outstanding_amount: number
  status: string; hold_expires_at: string | null; source: string
}
/** Bentuk booking dari endpoint publik: nomor WA disamarkan server. */
export interface PublicBooking {
  code: string; field: { id: number; name: string }
  customer: { name: string; phone_wa_masked: string }
  date: string; start_hour: number; end_hour: number
  total_amount: number; dp_amount: number; paid_amount: number; outstanding_amount: number
  status: string; hold_expires_at: string | null
}
export interface OperatingHour { day_of_week: number; open_hour: number; close_hour: number }
export interface AdminField { id: number; name: string; surface: string | null; is_active: boolean; operating_hours: OperatingHour[]; price_rules: PriceRule[] }
export interface MemberSchedule { id: number; field_id: number; day_of_week: number; start_hour: number; end_hour: number; valid_from: string; valid_until: string }
export interface Member {
  id: number; team_name: string; tier: string | null; active_from: string; active_until: string
  customer: { id: number; name: string; phone_wa: string }
  schedules: MemberSchedule[]
}
export interface MemberPayload {
  team_name: string; customer_name: string; customer_wa: string; tier?: string | null
  active_from: string; active_until: string
  schedule?: { field_id: number; day_of_week: number; start_hour: number; end_hour: number } | null
}
export interface VenueSettings {
  name: string; address: string | null; whatsapp_admin: string
  dp_percent: number; hold_minutes: number; payment_instructions: string | null
}
export interface ReportSummary {
  period: { from: string; to: string }; revenue: number; bookings_count: number
  booked_hours: number; capacity_hours: number; occupancy_percent: number
  peak_hours: { hour: number; bookings: number }[]
  arrears: { code: string; customer: string; phone_wa: string; field: string; date: string; outstanding_amount: number }[]
  arrears_total: number
}
export interface AdminUser { id: number; name: string; email: string }

/** Label Bahasa Indonesia untuk nama field dari backend. */
const FIELD_LABELS: Record<string, string> = {
  start_hour: 'Jam mulai', end_hour: 'Jam selesai', dp_percent: 'Persen DP',
  hold_minutes: 'Durasi tahan slot', price_per_hour: 'Harga per jam',
  customer_name: 'Nama pemesan', customer_wa: 'Nomor WhatsApp',
  whatsapp_admin: 'Nomor WhatsApp admin', name: 'Nama', email: 'Email',
  password: 'Kata sandi', date: 'Tanggal', field_id: 'Lapangan',
  team_name: 'Nama tim', day_type: 'Jenis hari', day_of_week: 'Hari',
  active_from: 'Tanggal mulai aktif', active_until: 'Tanggal akhir aktif',
  address: 'Alamat', payment_instructions: 'Instruksi pembayaran',
  amount: 'Jumlah pembayaran', method: 'Metode pembayaran', reason: 'Alasan',
  code: 'Kode booking', days: 'Jumlah hari',
}

/**
 * Terjemahkan pesan validasi Bahasa Inggris dari backend menjadi Bahasa
 * Indonesia. Backend kini mengirim pesan Bahasa Indonesia (lang/id), jadi
 * ini jaring pengaman untuk pesan yang belum tercakup.
 */
export function translateErrorMessage(raw: string, field?: string): string {
  // Ringkasan jumlah error dari Laravel masih berbahasa Inggris; terjemahkan.
  raw = raw.replace(/\(and (\d+) more errors?\)/, '(dan $1 kesalahan lagi)')
  const label = field ? (FIELD_LABELS[field] ?? field) : null
  const patterns: [RegExp, string][] = [
    [/^The .+ field is required\.$/, `${label ?? 'Field ini'} wajib diisi.`],
    [/^The .+ field must be an integer\.$/, `${label ?? 'Field ini'} harus berupa angka bulat.`],
    [/^The .+ field must be a number\.$/, `${label ?? 'Field ini'} harus berupa angka.`],
    [/^The .+ field must not be greater than (\d+)\.$/, `${label ?? 'Field ini'} maksimal $1.`],
    [/^The .+ field must be at least (\d+)\.$/, `${label ?? 'Field ini'} minimal $1.`],
    [/^The .+ field must be between (\d+) and (\d+)\.$/, `${label ?? 'Field ini'} harus antara $1 dan $2.`],
    [/^The .+ field must be a valid email address\.$/, 'Format email tidak valid.'],
    [/^The .+ field must be a valid date\.$/, `${label ?? 'Tanggal'} tidak valid.`],
    [/^The .+ field must be after .+\.$/, `${label ?? 'Tanggal'} harus setelah tanggal pembandingnya.`],
    [/^The selected .+ is invalid\.$/, `${label ?? 'Pilihan'} tidak valid.`],
    [/^The given data was invalid\.$/, 'Data yang dikirim tidak valid.'],
    [/^Unauthenticated\.$/, 'Sesi login berakhir. Silakan masuk lagi.'],
  ]
  for (const [pattern, replacement] of patterns) {
    if (pattern.test(raw)) return raw.replace(pattern, replacement)
  }
  return raw
}

async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  const res = await fetch(`${API_URL}${path}`, {
    ...options,
    credentials: 'include',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      ...options.headers,
    },
  })
  const body = await res.json().catch(() => ({}))
  if (!res.ok) {
    const firstEntry = body?.errors ? Object.entries(body.errors)[0] : null
    const firstField = firstEntry?.[0]
    const firstError = firstEntry ? (firstEntry[1] as string[])[0] : null
    const raw = (firstError as string) ?? body?.message ?? `Permintaan gagal (${res.status}).`
    const err = new Error(translateErrorMessage(raw, firstField)) as Error & { status: number }
    err.status = res.status
    throw err
  }
  return body as T
}

export interface ScheduleResponse { field: { id: number; name: string }; days: ScheduleDay[] }

/**
 * Retry sabar untuk query publik pertama: backend Render free tidur setelah
 * ±15 menit dan bangun dalam 25–60 detik, kadang dengan 502 cepat di
 * tengah jalan. Retry bawaan (3x, ±7 detik) menyerah sebelum server bangun
 * dan pengunjung pertama melihat kartu error (teramati live 2026-12-21).
 * Di sini kegagalan sementara (jaringan putus atau 5xx) dicoba ulang sampai
 * ±1 menit; error 4xx tidak diulang karena mengulang tidak mengubahnya.
 */
export function retrySabar(failureCount: number, error: unknown): boolean {
  const status = (error as { status?: number } | null)?.status
  const sementara = status === undefined || status >= 500
  return sementara && failureCount < 12
}
export const jedaRetrySabar = (attempt: number) => Math.min(1000 * 2 ** attempt, 5000)
/** Muatan awal halaman publik: venue, lapangan, dan jadwal lapangan pertama dalam satu request. */
export interface BootstrapResponse { venue: VenueInfo; fields: FieldInfo[]; schedule: ScheduleResponse | null }

export const api = {
  bootstrap: () => request<BootstrapResponse>('/bootstrap'),
  schedule: (fieldId: number) =>
    request<ScheduleResponse>(`/schedule?field_id=${fieldId}&days=7`),
  createBooking: (payload: { field_id: number; customer_name: string; customer_wa: string; date: string; start_hour: number; end_hour: number }) =>
    request<{ booking: PublicBooking; whatsapp_url: string }>('/bookings', { method: 'POST', body: JSON.stringify(payload) }),
  lookupBooking: (code: string) =>
    request<{ booking: PublicBooking }>(`/bookings/${encodeURIComponent(code)}`),
  login: (email: string, password: string) =>
    request<{ user: AdminUser }>('/admin/login', { method: 'POST', body: JSON.stringify({ email, password }) }),
  logout: () => request<{ message: string }>('/admin/logout', { method: 'POST', body: '{}' }),
  me: () => request<{ user: AdminUser }>('/admin/me'),
  adminBookings: () => request<{ bookings: Booking[] }>('/admin/bookings'),
  confirmDp: (id: number) => request<{ booking: Booking }>(`/admin/bookings/${id}/confirm-dp`, { method: 'POST', body: '{}' }),
  recordPayment: (id: number, kind: string, amount: number) =>
    request<{ booking: Booking }>(`/admin/bookings/${id}/payments`, { method: 'POST', body: JSON.stringify({ kind, amount, method: 'transfer' }) }),
  cancelBooking: (id: number) => request<{ booking: Booking }>(`/admin/bookings/${id}/cancel`, { method: 'POST', body: '{}' }),
  createBlock: (payload: { field_id: number; date: string; start_hour: number; end_hour: number; reason: string }) =>
    request('/admin/slot-blocks', { method: 'POST', body: JSON.stringify(payload) }),
  manualBooking: (payload: { field_id: number; customer_name: string; customer_wa: string; date: string; start_hour: number; end_hour: number }) =>
    request<{ booking: Booking }>('/admin/bookings', { method: 'POST', body: JSON.stringify(payload) }),
  report: () => request<ReportSummary>('/admin/reports/summary'),
  adminFields: () => request<{ fields: AdminField[] }>('/admin/fields'),
  createPriceRule: (fieldId: number, payload: { day_type: string; start_hour: number; end_hour: number; price_per_hour: number }) =>
    request<{ price_rule: PriceRule }>(`/admin/fields/${fieldId}/price-rules`, { method: 'POST', body: JSON.stringify(payload) }),
  updatePriceRule: (id: number, payload: { day_type: string; start_hour: number; end_hour: number; price_per_hour: number }) =>
    request<{ price_rule: PriceRule }>(`/admin/price-rules/${id}`, { method: 'PUT', body: JSON.stringify(payload) }),
  deletePriceRule: (id: number) =>
    request<{ message: string }>(`/admin/price-rules/${id}`, { method: 'DELETE' }),
  members: () => request<{ members: Member[] }>('/admin/members'),
  createMember: (payload: MemberPayload) =>
    request<{ member: Member }>('/admin/members', { method: 'POST', body: JSON.stringify(payload) }),
  updateMember: (id: number, payload: MemberPayload) =>
    request<{ member: Member }>(`/admin/members/${id}`, { method: 'PUT', body: JSON.stringify(payload) }),
  deleteMember: (id: number) =>
    request<{ message: string }>(`/admin/members/${id}`, { method: 'DELETE' }),
  settings: () => request<{ settings: VenueSettings }>('/admin/settings'),
  updateSettings: (payload: Partial<VenueSettings>) =>
    request<{ settings: VenueSettings }>('/admin/settings', { method: 'PUT', body: JSON.stringify(payload) }),
}

export const rupiah = (n: number) => 'Rp' + n.toLocaleString('id-ID')
export const jam = (h: number) => `${String(h).padStart(2, '0')}.00`
