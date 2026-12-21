export const STATUS_LABEL: Record<string, string> = {
  available: 'Kosong', booked: 'Terisi', hold: 'Menunggu DP',
  member: 'Member rutin', maintenance: 'Maintenance', past: 'Lewat',
}
export const STATUS_CLASS: Record<string, string> = {
  available: 'border-ink bg-lime/25 text-pine hover:-translate-y-0.5 hover:bg-lime/50 hover:shadow-[3px_3px_0_#0B1512] cursor-pointer',
  booked: 'border-clay/70 bg-clay/15 text-[#9C3312]',
  hold: 'border-amber bg-amber/25 text-[#8A5A12]',
  member: 'border-teal/70 bg-teal/15 text-teal',
  maintenance: 'slot-maintenance border-ink/40 text-ink/60',
  past: 'border-ink/20 bg-sand/50 text-ink/35',
}
export const BOOKING_STATUS_LABEL: Record<string, string> = {
  hold: 'Menunggu DP', confirmed: 'Terkonfirmasi', cancelled: 'Batal',
  expired: 'Kedaluwarsa', completed: 'Selesai', no_show: 'Tidak hadir',
}
export const BOOKING_STATUS_CLASS: Record<string, string> = {
  hold: 'border-amber bg-amber/25 text-[#8A5A12]',
  confirmed: 'border-moss bg-lime/30 text-pine',
  cancelled: 'border-clay/70 bg-clay/15 text-[#9C3312]',
  expired: 'border-ink/30 bg-sand text-ink/50',
  completed: 'border-teal/70 bg-teal/15 text-teal',
  no_show: 'border-clay/70 bg-clay/15 text-[#9C3312]',
}

const tanggalFmt = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })
export function formatTanggal(date: string): string {
  return tanggalFmt.format(new Date(`${date}T00:00:00`))
}
