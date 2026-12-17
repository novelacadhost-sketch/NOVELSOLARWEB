/**
 * The printable raffle poster: one A4 page with the QR code and the same address
 * written out for anyone who cannot scan. Text is real text (selectable, sharp at
 * any size) and both the QR code and the address are clickable links.
 */
export interface RafflePosterOptions {
  /** PNG data URL of the QR code. */
  qr: string
  /** PNG data URL of the logo, or null to leave it out. */
  logo: { dataUrl: string; width: number; height: number } | null
  /** Full address the QR code opens, e.g. https://novelsolar.com/raffledraw */
  url: string
  eventName: string
  eventDate: string
}

const NAVY: [number, number, number] = [11, 31, 107]
const SLATE: [number, number, number] = [100, 116, 139]

export async function buildRafflePosterPdf(o: RafflePosterOptions): Promise<Blob> {
  const { jsPDF } = await import('jspdf')
  const doc = new jsPDF({ unit: 'mm', format: 'a4', orientation: 'portrait' })
  const W = 210
  const shown = o.url.replace(/^https?:\/\//, '')

  // Header band with the logo on a white card.
  doc.setFillColor(...NAVY)
  doc.rect(0, 0, W, 58, 'F')
  if (o.logo) {
    const h = 18
    const w = Math.min((o.logo.width / o.logo.height) * h, 80)
    doc.setFillColor(255, 255, 255)
    doc.roundedRect((W - w) / 2 - 8, 12, w + 16, h + 10, 4, 4, 'F')
    doc.addImage(o.logo.dataUrl, 'PNG', (W - w) / 2, 16, w, h)
  }
  doc.setTextColor(255, 255, 255)
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(13)
  doc.text(o.eventName.toUpperCase(), W / 2, 45, { align: 'center', charSpace: 0.8 })
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(11)
  doc.text(o.eventDate, W / 2, 52, { align: 'center' })

  // Heading.
  doc.setTextColor(...NAVY)
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(36)
  doc.text('Win a prize at the party!', W / 2, 84, { align: 'center' })
  doc.setTextColor(...SLATE)
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(16)
  doc.text('Scan the code to get your raffle number', W / 2, 96, { align: 'center' })

  // QR code.
  const qr = 104
  const qx = (W - qr) / 2
  const qy = 108
  doc.setDrawColor(226, 232, 240)
  doc.setLineWidth(0.6)
  doc.roundedRect(qx - 6, qy - 6, qr + 12, qr + 12, 5, 5, 'S')
  doc.addImage(o.qr, 'PNG', qx, qy, qr, qr)
  doc.link(qx, qy, qr, qr, { url: o.url })

  // The same address, to type in.
  doc.setTextColor(...SLATE)
  doc.setFontSize(14)
  doc.text("Can't scan? Type this into your phone:", W / 2, 238, { align: 'center' })
  doc.setTextColor(...NAVY)
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(30)
  doc.textWithLink(shown, W / 2, 252, { align: 'center', url: o.url })

  // Footer.
  doc.setTextColor(...SLATE)
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(11)
  doc.text('Open to staff, partners and their guests. One ticket per phone number.', W / 2, 273, { align: 'center' })
  doc.text('Save your ticket picture and keep it: you will need it if you win.', W / 2, 280, { align: 'center' })

  doc.setProperties({ title: `${o.eventName}: raffle poster`, author: 'Novel Solar' })
  return doc.output('blob')
}
