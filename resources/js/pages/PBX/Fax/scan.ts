// Only embed bitmap pixels re-encoded by this origin, never arbitrary input bytes.
export type Scan = { jpeg: Blob; width: number; height: number; preview: string };

export async function scanPhoto(file: File): Promise<Scan> {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size > 16 * 1024 * 1024) throw Error('image');
  const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
  try {
    const factor = Math.min(1, 2000 / Math.max(bitmap.width, bitmap.height));
    const width = Math.round(factor * bitmap.width);
    const height = Math.round(factor * bitmap.height);
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    if (!ctx || Math.min(width, height) < 32) throw Error('dimensions');
    ctx.fillStyle = 'white';
    ctx.fillRect(0, 0, width, height);
    ctx.filter = 'grayscale(1) contrast(1.15)';
    ctx.drawImage(bitmap, 0, 0, width, height);
    const jpeg = await new Promise<Blob>((resolve, reject) =>
      canvas.toBlob(blob => blob?.type === 'image/jpeg' ? resolve(blob) : reject(Error('jpeg')), 'image/jpeg', 0.82));
    return { jpeg, width, height, preview: URL.createObjectURL(jpeg) };
  } finally {
    bitmap.close();
  }
}

export function scanPdf(scans: Scan[]): File {
  if (!scans.length || scans.length > 50) throw Error('pages');
  const chunks: BlobPart[] = [];
  const offsets: number[] = [0];
  let pos = 0;
  function append(part: string | Blob) {
    chunks.push(part);
    pos += typeof part === 'string' ? part.length : part.size; // PDF syntax here is ASCII.
  }
  function object(content: string) {
    offsets.push(pos);
    append(`${offsets.length - 1} 0 obj\n${content}\n`);
  }
  append('%PDF-1.4\n');
  object('<< /Type /Catalog /Pages 2 0 R >>\nendobj');
  const kids = scans.map((_, i) => `${3 + i * 3} 0 R`).join(' ');
  object(`<< /Type /Pages /Kids [${kids}] /Count ${scans.length} >>\nendobj`);
  scans.forEach(({ width, height, jpeg }, i) => {
    const id = 3 + i * 3;
    const scale = Math.min(559 / width, 806 / height);
    const w = Math.round(width * scale);
    const h = Math.round(height * scale);
    const paint = `q ${w} 0 0 ${h} ${(595 - w) / 2} ${(842 - h) / 2} cm /Photo Do Q\n`;
    object(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents ${id + 1} 0 R /Resources << /XObject << /Photo ${id + 2} 0 R >> >> >>\nendobj`);
    object(`<< /Length ${paint.length} >>\nstream\n${paint}endstream\nendobj`);
    object(`<< /Type /XObject /Subtype /Image /Filter /DCTDecode /Width ${width} /Height ${height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Length ${jpeg.size} >>\nstream`);
    append(jpeg);
    append('\nendstream\nendobj\n');
  });
  const xref = pos;
  append(`xref\n0 ${offsets.length}\n0000000000 65535 f \n`);
  offsets.slice(1).forEach(offset => append(String(offset).padStart(10, '0') + ' 00000 n \n'));
  append(`trailer\n<< /Size ${offsets.length} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`);
  if (pos > 4 * 1024 * 1024) throw Error('size');
  return new File(chunks, 'fax-scan.pdf', { type: 'application/pdf' });
}
