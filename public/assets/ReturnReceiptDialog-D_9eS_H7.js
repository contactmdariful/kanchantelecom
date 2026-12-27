import{s as h,ak as $,r as N,u as _,j as d,B as x,d as R,g as T}from"./index-DXCoun1m.js";import{R as j,a as C,b as D,d as I}from"./responsive-dialog-D-pJDRIT.js";import{T as f,t as P,s as k,p as E,a as A}from"./thermalPrint-Deeg8rpq.js";import{f as z,h as q}from"./datetime-lpuheN0g.js";import{P as g}from"./printer-B2KYjOeP.js";const u=e=>Math.round((Number(e)||0)*100)/100;function S(e){const n=u(e.returnValue),t=u(Math.min(n,Math.max(e.invoiceDue,0))),a=u(n-t),o=u(e.newItemsTotal);return{returnValue:n,dueCut:t,credit:a,newItemsTotal:o,creditUsed:u(Math.min(a,o)),customerPays:u(Math.max(o-a,0)),refund:u(Math.max(a-o,0))}}const b=e=>[e?.imei1,e?.serial_number,e?.barcode].find(Boolean)||"",v=e=>e?.business_invoice_no||e?.invoice_no||"";function B(e,n,t){const a=S({returnValue:Number(e.total_return_value),invoiceDue:Number(e.due_adjustment_amount),newItemsTotal:Number(e.exchange_value)}),o=n.filter(s=>s.status!=="voided"||e.is_deleted),r=o.filter(s=>s.type==="credit").map(s=>({account:s.accounts?.name||"",amount:Number(s.amount)})),i=r.reduce((s,c)=>s+c.amount,0);return{returnNo:e.business_return_no||e.return_no||"",date:e.created_at,cancelled:!!e.is_deleted||e.status==="cancelled",customerName:e.customers?.name||"Walk-in Customer",customerPhone:e.customers?.phone||"",invoiceNo:v(e.sale),exchangeNo:v(e.exchange_sale),returned:(e.items||[]).map(s=>({name:s.products?.name||"Item",ids:b(s.stock_items),qty:Number(s.quantity),amount:Number(s.return_price)})),taken:t.map(s=>({name:s.product_name||"Item",ids:b(s.stock_items),qty:Number(s.quantity),amount:Number(s.total)})),returnValue:a.returnValue,dueCut:a.dueCut,creditUsed:a.creditUsed,newItemsTotal:a.newItemsTotal,paid:r,refunded:Number(e.refund_amount)||0,refundAccounts:o.filter(s=>s.type==="debit").map(s=>s.accounts?.name).filter(Boolean).join(", "),newDue:Math.max(Math.round((a.newItemsTotal-a.creditUsed-i)*100)/100,0)}}async function V(e){const{data:n,error:t}=await h.from("returns").select(`*, customers(name, phone),
      sale:sale_id(invoice_no, business_invoice_no),
      exchange_sale:exchange_sale_id(invoice_no, business_invoice_no),
      items:return_items(*, products(name), stock_items(imei1, serial_number, barcode))`).eq("id",e).maybeSingle();if(t)throw t;if(!n)throw new Error("Return not found");const{data:a,error:o}=await h.from("transactions").select("type, amount, status, accounts(name)").eq("reference_type","return").eq("reference_id",e);if(o)throw o;let r=[];const i=n.exchange_sale_id;if(i){const{data:s,error:c}=await h.from("sale_items").select("product_name, quantity, total, stock_items(imei1, serial_number, barcode)").eq("sale_id",i);if(c)throw c;r=s||[]}return B(n,a||[],r)}const m=e=>String(e??"").replace(/[&<>"]/g,n=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;"})[n]),l=e=>m(q(e));function y(e,n){const t=(i,s,c="")=>`<div class="row ${c}"><span>${m(i)}</span><span>${s}</span></div>`,a=(i,s,c)=>`
    <h3>${i}</h3>
    <table><thead><tr><th>Item</th><th class="r">Qty</th><th class="r">Amount</th></tr></thead><tbody>
      ${s.map(p=>`<tr><td><b>${m(p.name)}</b>${p.ids?`<div class="sub">${m(p.ids)}</div>`:""}</td>
        <td class="r">${m(p.qty)}</td><td class="r">${l(p.amount)}</td></tr>`).join("")}
      <tr class="sum"><td colspan="2">Total</td><td class="r">${l(c)}</td></tr>
    </tbody></table>`,o=[n.phone1,n.phone2].filter(Boolean).join(", "),r=e.taken.length>0;return`
    <div class="c head">
      ${n.logoUrl?`<img src="${m(n.logoUrl)}" alt="">`:""}
      <h1>${m(n.displayName)}</h1>
      ${n.addressLines.map(i=>`<div>${m(i)}</div>`).join("")}
      ${o?`<div>${m(o)}</div>`:""}
    </div>
    <h2 class="c">${r?"EXCHANGE INVOICE":"RETURN INVOICE"}${e.cancelled?" (VOIDED)":""}</h2>
    ${t("Return No",m(e.returnNo))}
    ${t("Date",m(z(e.date)))}
    ${t("Customer",m(e.customerName))}
    ${e.customerPhone?t("Phone",m(e.customerPhone)):""}
    ${t("Old Invoice",m(e.invoiceNo))}
    ${e.exchangeNo?t("New Invoice",m(e.exchangeNo)):""}
    ${a("Returned by Customer",e.returned,e.returnValue)}
    ${r?a("New Items Taken",e.taken,e.newItemsTotal):""}
    <h3>Settlement</h3>
    ${t("Return Value",l(e.returnValue))}
    ${e.dueCut>0?t("Less: Old Due Cleared",`-${l(e.dueCut)}`):""}
    ${r?t("New Items Total",l(e.newItemsTotal)):""}
    ${r?t("Less: Paid by Returned Items",`-${l(e.creditUsed)}`):""}
    ${e.paid.map(i=>t(`Customer Paid${i.account?` (${i.account})`:""}`,l(i.amount),"strong")).join("")}
    ${e.refunded>0?t(`Refunded to Customer${e.refundAccounts?` (${e.refundAccounts})`:""}`,l(e.refunded),"strong"):""}
    ${e.newDue>0?t("Due on New Invoice",l(e.newDue),"strong"):""}
    ${!e.paid.length&&!e.refunded&&!e.newDue?t("Cash Paid / Refunded",l(0),"strong"):""}
    <div class="sign"><span>Customer Signature</span><span>Authorised Signature</span></div>
    <div class="c foot">Thank you, please come again.</div>`}const w=`
  .c { text-align: center; } .r { text-align: right; white-space: nowrap; }
  .head img { max-height: 44px; max-width: 60%; object-fit: contain; }
  h2 { margin: 6px 0; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 3px 0; letter-spacing: 1px; }
  h3 { margin: 8px 0 2px; text-transform: uppercase; }
  table { width: 100%; border-collapse: collapse; }
  th { text-align: left; border-bottom: 1px solid #000; } th.r { text-align: right; }
  td { padding: 2px 0; vertical-align: top; } .sub { font-size: .85em; }
  tr.sum td { border-top: 1px dashed #000; font-weight: 700; }
  .row { display: flex; justify-content: space-between; gap: 8px; margin: 1px 0; }
  .row span:last-child { white-space: nowrap; }
  .row.strong { font-weight: 700; font-size: 1.15em; border-top: 1px solid #000; padding-top: 3px; margin-top: 3px; }
  .sign { display: flex; justify-content: space-between; margin-top: 34px; font-size: .85em; }
  .sign span { border-top: 1px solid #000; padding-top: 2px; width: 45%; text-align: center; }
  .foot { margin-top: 8px; }`;function O(e,n,t){const a=f[t].body<60;return`<!DOCTYPE html><html><head><meta charset="utf-8"><style>${P(t)}
    body { font-family: 'Roboto', 'Noto Sans Bengali', Arial, sans-serif; font-size: ${a?11:12.5}px; }
    h1 { font-size: ${a?14:16}px; } h2 { font-size: ${a?12:13}px; } h3 { font-size: ${a?11:12}px; }
    ${w}
  </style></head><body>${y(e,n)}</body></html>`}function M(e,n){return`<!DOCTYPE html><html><head><meta charset="utf-8"><title>${m(e.returnNo)}</title><style>
    @page { size: A4 portrait; margin: 14mm; }
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Roboto', 'Noto Sans Bengali', Arial, sans-serif; font-size: 13px; color: #000; }
    h1 { font-size: 24px; } h2 { font-size: 16px; } h3 { font-size: 13px; }
    ${w}
    td { padding: 5px 0; border-bottom: 1px solid #ddd; } tr { break-inside: avoid; }
    .sign { margin-top: 70px; }
  </style></head><body>${y(e,n)}</body></html>`}function U(e){const n=document.createElement("iframe");n.setAttribute("aria-hidden","true"),n.style.cssText="position:fixed;left:-10000px;top:0;border:0;width:210mm;height:297mm;",document.body.appendChild(n);const t=n.contentDocument;t.open(),t.write(e),t.close();const a=Array.from(t.images).map(o=>o.complete?Promise.resolve():new Promise(r=>{o.onload=o.onerror=()=>r()}));Promise.race([Promise.all(a),new Promise(o=>setTimeout(o,1500))]).then(()=>{const o=n.contentWindow;o.addEventListener("afterprint",()=>setTimeout(()=>n.remove(),500)),setTimeout(()=>n.remove(),5*60*1e3),o.focus(),o.print()})}function F({returnId:e,onClose:n}){const{branding:t}=$(),[a,o]=N.useState(()=>k()),{data:r,error:i}=_({queryKey:["return_invoice",e],enabled:!!e,staleTime:0,queryFn:()=>V(e)}),s=r?O(r,t,a):"";return d.jsxs(j,{open:!!e,onOpenChange:c=>!c&&n(),className:"sm:max-w-md",children:[d.jsxs(C,{className:"pr-12",children:[d.jsx(D,{className:"text-left",children:"Return / Exchange Invoice"}),d.jsxs("div",{className:"flex flex-wrap gap-2",children:[d.jsxs(x,{size:"sm",disabled:!r,onClick:()=>E(s,a),children:[d.jsx(g,{className:"h-4 w-4 mr-1"})," POS Print"]}),d.jsxs(x,{size:"sm",variant:"outline",disabled:!r,onClick:()=>U(M(r,t)),children:[d.jsx(g,{className:"h-4 w-4 mr-1"})," A4 Invoice"]})]})]}),d.jsxs(I,{className:"space-y-3",children:[d.jsx("div",{className:"inline-flex rounded-md border overflow-hidden",children:Object.keys(f).map(c=>d.jsx("button",{type:"button","aria-pressed":a===c,onClick:()=>{o(c),A(c)},className:R("px-2.5 py-1 text-xs",a===c?"bg-primary text-primary-foreground font-medium":"bg-background hover:bg-muted"),children:f[c].label},c))}),i?d.jsx("p",{className:"text-sm text-destructive",children:i.message}):r?d.jsx("iframe",{title:"Invoice preview",srcDoc:s,className:"w-full h-[55vh] rounded-md border bg-white"}):d.jsx(T,{className:"h-80 w-full"})]})]})}export{F as R,S as s,B as t};
