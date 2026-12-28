import { createPortal } from 'react-dom';
import type { Invoice } from './Invoices';
import './invoice-print.css';

type Sheet = Invoice & { due_date?: string | null; subtotal: string; tax: string };
export type Adjustment = { gross: string; discount: string; surcharge: string; discount_amount: string; surcharge_amount: string };

export function Breakdown({ terms, ar, currency }: { terms: Adjustment; ar: boolean; currency: string }) {
  return <>
    <p>{ar ? 'الخصم' : 'Discount'} <bdi dir="ltr">{terms.discount}% · −{terms.discount_amount} {currency}</bdi></p>
    <p>{ar ? 'الرسم الإضافي' : 'Surcharge'} <bdi dir="ltr">{terms.surcharge}% · +{terms.surcharge_amount} {currency}</bdi></p>
  </>;
}

type Entry = { adjustments?: Adjustment; amount: string; count: number; tax_percent?: string };

export default function InvoicePrint({ invoice, items, ar, status }: {
  invoice: Sheet; items: Entry[]; ar: boolean; status: string;
}) {
  const amount = (value: string) => <bdi dir="ltr">{value} {invoice.currency}</bdi>;
  return (
    <>
      <button type="button" className="nx-btn-secondary" onClick={() => window.print()}>
        {ar ? 'طباعة أو حفظ PDF' : 'Print or save PDF'}
      </button>
      {typeof document !== 'undefined' && createPortal(
        <article className="nx-invoice-sheet" lang={ar ? 'ar' : 'en'} dir={ar ? 'rtl' : 'ltr'}>
          <header><bdi dir="ltr">NEXVARY CX CLOUD</bdi> <strong>{status}</strong></header>
          <h1>{ar ? 'فاتورة الخدمات' : 'Service invoice'}</h1>
          <bdi dir="ltr">{invoice.invoice_number}</bdi>
          <dl>
            {invoice.due_date && <div><dt>{ar ? 'تاريخ الاستحقاق' : 'Due date'}</dt><dd><bdi dir="ltr">{invoice.due_date}</bdi></dd></div>}
            <div><dt>{ar ? 'حساب الفوترة' : 'Billing account'}</dt><dd><bdi>{invoice.account?.name}</bdi></dd></div>
            <div><dt>{ar ? 'فترة الفاتورة' : 'Billing period'}</dt><dd><bdi dir="ltr">{invoice.period_from} – {invoice.period_to}</bdi></dd></div>
          </dl>
          <table>
            <thead><tr>
              <th>{ar ? 'الخدمة' : 'Service'}</th>
              <th>{ar ? 'العدد' : 'Count'}</th>
              <th>{ar ? 'المبلغ' : 'Amount'}</th>
            </tr></thead>
            <tbody>
              {items.map((item, index) => <tr key={index}>
                <td>{ar ? 'رسوم المكالمات' : 'Call charges'}</td>
                <td>{item.count}</td>
                <td>{amount(item.adjustments?.gross ?? item.amount)}</td>
              </tr>)}
            </tbody>
          </table>
          <section>
            {items[0]?.adjustments && <Breakdown terms={items[0].adjustments} ar={ar} currency={invoice.currency} />}
            <p>{ar ? 'المجموع الفرعي' : 'Subtotal'} {amount(invoice.subtotal)}</p>
            <p><span>{ar ? 'الضريبة' : 'Tax'} {items[0]?.tax_percent && <bdi dir="ltr">{items[0].tax_percent}%</bdi>}</span> {amount(invoice.tax)}</p>
            <p>{ar ? 'الإجمالي' : 'Total'} {amount(invoice.total)}</p>
          </section>
          {invoice.status === 'draft' && <footer>{ar ? 'مسودة للمراجعة فقط. لا تُعدّ مطالبة بالدفع.' : 'Draft for review only. No payment is requested.'}</footer>}
        </article>, document.body)}
    </>
  );
}
