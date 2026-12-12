// Klien API ArenaKu. URL backend diatur lewat VITE_API_URL (lihat .env.example).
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

async function request<T>(path: string, options: RequestInit = {}, token?: string | null): Promise<T> {
  const res = await fetch(`${API_URL}${path}`, {
    ...options,
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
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
    request<{ booking: Booking; whatsapp_url: string }>('/bookings', { method: 'POST', body: JSON.stringify(payload) }),
  login: (email: string, password: string) =>
    request<{ token: string; user: { name: string; email: string } }>('/admin/login', { method: 'POST', body: JSON.stringify({ email, password }) }),
  adminBookings: (token: string) => request<{ bookings: Booking[] }>('/admin/bookings', {}, token),
  confirmDp: (token: string, id: number) => request<{ booking: Booking }>(`/admin/bookings/${id}/confirm-dp`, { method: 'POST', body: '{}' }, token),
  recordPayment: (token: string, id: number, kind: string, amount: number) =>
    request<{ booking: Booking }>(`/admin/bookings/${id}/payments`, { method: 'POST', body: JSON.stringify({ kind, amount, method: 'transfer' }) }, token),
  cancelBooking: (token: string, id: number) => request<{ booking: Booking }>(`/admin/bookings/${id}/cancel`, { method: 'POST', body: '{}' }, token),
  createBlock: (token: string, payload: { field_id: number; date: string; start_hour: number; end_hour: number; reason: string }) =>
    request('/admin/slot-blocks', { method: 'POST', body: JSON.stringify(payload) }, token),
  manualBooking: (token: string, payload: { field_id: number; customer_name: string; customer_wa: string; date: string; start_hour: number; end_hour: number }) =>
    request<{ booking: Booking }>('/admin/bookings', { method: 'POST', body: JSON.stringify(payload) }, token),
  report: (token: string) => request<ReportSummary>('/admin/reports/summary', {}, token),
  adminFields: (token: string) => request<{ fields: AdminField[] }>('/admin/fields', {}, token),
  createPriceRule: (token: string, fieldId: number, payload: { day_type: string; start_hour: number; end_hour: number; price_per_hour: number }) =>
    request<{ price_rule: PriceRule }>(`/admin/fields/${fieldId}/price-rules`, { method: 'POST', body: JSON.stringify(payload) }, token),
  updatePriceRule: (token: string, id: number, payload: { day_type: string; start_hour: number; end_hour: number; price_per_hour: number }) =>
    request<{ price_rule: PriceRule }>(`/admin/price-rules/${id}`, { method: 'PUT', body: JSON.stringify(payload) }, token),
  deletePriceRule: (token: string, id: number) =>
    request<{ message: string }>(`/admin/price-rules/${id}`, { method: 'DELETE' }, token),
  members: (token: string) => request<{ members: Member[] }>('/admin/members', {}, token),
  createMember: (token: string, payload: MemberPayload) =>
    request<{ member: Member }>('/admin/members', { method: 'POST', body: JSON.stringify(payload) }, token),
  updateMember: (token: string, id: number, payload: MemberPayload) =>
    request<{ member: Member }>(`/admin/members/${id}`, { method: 'PUT', body: JSON.stringify(payload) }, token),
  deleteMember: (token: string, id: number) =>
    request<{ message: string }>(`/admin/members/${id}`, { method: 'DELETE' }, token),
  settings: (token: string) => request<{ settings: VenueSettings }>('/admin/settings', {}, token),
  updateSettings: (token: string, payload: Partial<VenueSettings>) =>
    request<{ settings: VenueSettings }>('/admin/settings', { method: 'PUT', body: JSON.stringify(payload) }, token),
}

export const rupiah = (n: number) => 'Rp' + n.toLocaleString('id-ID')
export const jam = (h: number) => `${String(h).padStart(2, '0')}.00`
