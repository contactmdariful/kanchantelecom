import{bL as w,s as h,am as N,r as _,u as R,j as l,B as x,d as T,g as j}from"./index-DbHTQNd6.js";import{R as C,a as D,b as I,d as P}from"./responsive-dialog-BQwdHrS8.js";import{T as f,t as E,s as k,p as A,a as z}from"./thermalPrint-CkXO-sqt.js";import{f as q,h as S}from"./datetime-IUbcbT9x.js";import{P as g}from"./printer-kEYooFhj.js";const u=e=>Math.round((Number(e)||0)*100)/100;function B(e){const t=u(e.returnValue),n=u(Math.min(t,Math.max(e.invoiceDue,0))),a=u(t-n),o=u(e.newItemsTotal);return{returnValue:t,dueCut:n,credit:a,newItemsTotal:o,creditUsed:u(Math.min(a,o)),customerPays:u(Math.max(o-a,0)),refund:u(Math.max(a-o,0))}}const b=e=>[e?.imei1,e?.serial_number,e?.barcode].find(Boolean)||"",v=e=>e?.business_invoice_no||e?.invoice_no||"";function V(e,t,n){const a=B({returnValue:Number(e.total_return_value),invoiceDue:Number(e.due_adjustment_amount),newItemsTotal:Number(e.exchange_value)}),o=t.filter(s=>s.status!=="voided"||e.is_deleted),r=o.filter(s=>s.type==="credit").map(s=>({account:s.accounts?.name||"",amount:Number(s.amount)})),i=r.reduce((s,m)=>s+m.amount,0);return{returnNo:e.business_return_no||e.return_no||"",date:e.created_at,cancelled:!!e.is_deleted||e.status==="cancelled",customerName:e.customers?.name||"Walk-in Customer",customerPhone:e.customers?.phone||"",invoiceNo:v(e.sale),exchangeNo:v(e.exchange_sale),returned:(e.items||[]).map(s=>({name:s.products?.name||"Item",ids:b(s.stock_items),qty:Number(s.quantity),amount:Number(s.return_price)})),taken:n.map(s=>({name:s.product_name||"Item",ids:b(s.stock_items),qty:Number(s.quantity),amount:Number(s.total)})),returnValue:a.returnValue,dueCut:a.dueCut,creditUsed:a.creditUsed,newItemsTotal:a.newItemsTotal,paid:r,refunded:Number(e.refund_amount)||0,refundAccounts:o.filter(s=>s.type==="debit").map(s=>s.accounts?.name).filter(Boolean).join(", "),newDue:Math.max(Math.round((a.newItemsTotal-a.creditUsed-i)*100)/100,0)}}async function O(e){const{data:t,error:n}=await h.from("returns").select(`*, customers(name, phone),
      sale:sale_id(invoice_no, business_invoice_no),
      exchange_sale:exchange_sale_id(invoice_no, business_invoice_no),
      items:return_items(*, products(name), stock_items(imei1, serial_number, barcode))`).eq("id",e).maybeSingle();if(n)throw n;if(!t)throw new Error("Return not found");const{data:a,error:o}=await h.from("transactions").select("type, amount, status, accounts(name)").eq("reference_type","return").eq("reference_id",e);if(o)throw o;let r=[];const i=t.exchange_sale_id;if(i){const{data:s,error:m}=await h.from("sale_items").select("product_name, quantity, total, stock_items(imei1, serial_number, barcode)").eq("sale_id",i);if(m)throw m;r=s||[]}return V(t,a||[],r)}const c=e=>String(e??"").replace(/[&<>"]/g,t=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;"})[t]),d=e=>c(S(e));function y(e,t){const n=(i,s,m="")=>`<div class="row ${m}"><span>${c(i)}</span><span>${s}</span></div>`,a=(i,s,m)=>`
    <h3>${i}</h3>
    <table><thead><tr><th>Item</th><th class="r">Qty</th><th class="r">Amount</th></tr></thead><tbody>
      ${s.map(p=>`<tr><td><b>${c(p.name)}</b>${p.ids?`<div class="sub">${c(p.ids)}</div>`:""}</td>
        <td class="r">${c(p.qty)}</td><td class="r">${d(p.amount)}</td></tr>`).join("")}
      <tr class="sum"><td colspan="2">Total</td><td class="r">${d(m)}</td></tr>
    </tbody></table>`,o=[t.phone1,t.phone2].filter(Boolean).join(", "),r=e.taken.length>0;return`
    <div class="c head">
      ${t.logoUrl?`<img src="${c(t.logoUrl)}" alt="">`:""}
      <h1>${c(t.displayName)}</h1>
      ${t.addressLines.map(i=>`<div>${c(i)}</div>`).join("")}
      ${o?`<div>${c(o)}</div>`:""}
      ${t.legalLine?`<div class="sub">${c(t.legalLine)}</div>`:""}
    </div>
    <h2 class="c">${r?"EXCHANGE INVOICE":"RETURN INVOICE"}${e.cancelled?" (VOIDED)":""}</h2>
    ${n("Return No",c(e.returnNo))}
    ${n("Date",c(q(e.date)))}
    ${n("Customer",c(e.customerName))}
    ${e.customerPhone?n("Phone",c(e.customerPhone)):""}
    ${n("Old Invoice",c(e.invoiceNo))}
    ${e.exchangeNo?n("New Invoice",c(e.exchangeNo)):""}
    ${a("Returned by Customer",e.returned,e.returnValue)}
    ${r?a("New Items Taken",e.taken,e.newItemsTotal):""}
    <h3>Settlement</h3>
    ${n("Return Value",d(e.returnValue))}
    ${e.dueCut>0?n("Less: Old Due Cleared",`-${d(e.dueCut)}`):""}
    ${r?n("New Items Total",d(e.newItemsTotal)):""}
    ${r?n("Less: Paid by Returned Items",`-${d(e.creditUsed)}`):""}
    ${e.paid.map(i=>n(`Customer Paid${i.account?` (${i.account})`:""}`,d(i.amount),"strong")).join("")}
    ${e.refunded>0?n(`Refunded to Customer${e.refundAccounts?` (${e.refundAccounts})`:""}`,d(e.refunded),"strong"):""}
    ${e.newDue>0?n("Due on New Invoice",d(e.newDue),"strong"):""}
    ${!e.paid.length&&!e.refunded&&!e.newDue?n("Cash Paid / Refunded",d(0),"strong"):""}
    <div class="sign"><span>Customer Signature</span><span>Authorised Signature</span></div>
    <div class="c foot">Thank you, please come again.</div>
    ${(t.footerLines||[]).map(i=>`<div class="c sub">${c(i)}</div>`).join("")}`}const $=`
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
  .foot { margin-top: 8px; }`;function L(e,t,n){const a=f[n].body<60;return`<!DOCTYPE html><html><head><meta charset="utf-8"><style>${E(n)}
    body { font-family: 'Roboto', 'Noto Sans Bengali', Arial, sans-serif; font-size: ${a?11:12.5}px; }
    h1 { font-size: ${a?14:16}px; } h2 { font-size: ${a?12:13}px; } h3 { font-size: ${a?11:12}px; }
    ${$}
  </style></head><body>${y(e,t)}</body></html>`}function M(e,t){return`<!DOCTYPE html><html><head><meta charset="utf-8"><title>${c(e.returnNo)}</title><style>
    @page { size: A4 portrait; margin: 14mm; }
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Roboto', 'Noto Sans Bengali', Arial, sans-serif; font-size: 13px; color: #000; }
    h1 { font-size: 24px; } h2 { font-size: 16px; } h3 { font-size: 13px; }
    ${$}
    td { padding: 5px 0; border-bottom: 1px solid #ddd; } tr { break-inside: avoid; }
    .sign { margin-top: 70px; }
  </style></head><body>${y(e,t)}</body></html>`}function U(e){const t=document.createElement("iframe");t.setAttribute("aria-hidden","true"),t.style.cssText="position:fixed;left:-10000px;top:0;border:0;width:210mm;height:297mm;",document.body.appendChild(t);const n=t.contentDocument;n.open(),n.write(e),n.close();const a=Array.from(n.images).map(o=>o.complete?Promise.resolve():new Promise(r=>{o.onload=o.onerror=()=>r()}));Promise.race([Promise.all(a),new Promise(o=>setTimeout(o,1500))]).then(()=>{const o=t.contentWindow;o.addEventListener("afterprint",()=>setTimeout(()=>t.remove(),500)),setTimeout(()=>t.remove(),5*60*1e3),o.focus(),w(o)})}function G({returnId:e,onClose:t}){const{branding:n}=N(),[a,o]=_.useState(()=>k()),{data:r,error:i}=R({queryKey:["return_invoice",e],enabled:!!e,staleTime:0,queryFn:()=>O(e)}),s=r?L(r,n,a):"";return l.jsxs(C,{open:!!e,onOpenChange:m=>!m&&t(),className:"sm:max-w-md",children:[l.jsxs(D,{className:"pr-12",children:[l.jsx(I,{className:"text-left",children:"Return / Exchange Invoice"}),l.jsxs("div",{className:"flex flex-wrap gap-2",children:[l.jsxs(x,{size:"sm",disabled:!r,onClick:()=>A(s,a),children:[l.jsx(g,{className:"h-4 w-4 mr-1"})," POS Print"]}),l.jsxs(x,{size:"sm",variant:"outline",disabled:!r,onClick:()=>U(M(r,n)),children:[l.jsx(g,{className:"h-4 w-4 mr-1"})," A4 Invoice"]})]})]}),l.jsxs(P,{className:"space-y-3",children:[l.jsx("div",{className:"inline-flex rounded-md border overflow-hidden",children:Object.keys(f).map(m=>l.jsx("button",{type:"button","aria-pressed":a===m,onClick:()=>{o(m),z(m)},className:T("px-2.5 py-1 text-xs",a===m?"bg-primary text-primary-foreground font-medium":"bg-background hover:bg-muted"),children:f[m].label},m))}),i?l.jsx("p",{className:"text-sm text-destructive",children:i.message}):r?l.jsx("iframe",{title:"Invoice preview",srcDoc:s,className:"w-full h-[55vh] rounded-md border bg-white"}):l.jsx(j,{className:"h-80 w-full"})]})]})}export{G as R,B as s,V as t};
