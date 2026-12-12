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
    const firstError = body?.errors ? Object.values(body.errors).flat()[0] : null
    throw new Error((firstError as string) ?? body?.message ?? `Permintaan gagal (${res.status}).`)
  }
  return body as T
}

export const api = {
  venue: () => request<{ venue: VenueInfo; fields: FieldInfo[] }>('/venue'),
  schedule: (fieldId: number) =>
    request<{ field: { id: number; name: string }; days: ScheduleDay[] }>(`/schedule?field_id=${fieldId}&days=7`),
  createBooking: (payload: { field_id: number; customer_name: string; customer_wa: string; date: string; start_hour: number; end_hour: number }) =>
    request<{ booking: PublicBooking; whatsapp_url: string }>('/bookings', { method: 'POST', body: JSON.stringify(payload) }),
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
