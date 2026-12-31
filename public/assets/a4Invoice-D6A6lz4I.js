import{_ as k}from"./pdf-BBzSz8WY.js";import{bL as K}from"./index-DbHTQNd6.js";import{f as D,h as p}from"./datetime-IUbcbT9x.js";import"./scanner-QlyQ_lWm.js";const g=794,u=1123,a=t=>String(t??"").replace(/[&<>"']/g,n=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"})[n]),I={cash:"Cash",mobile_banking:"Mobile Banking",bank:"Bank Transfer",mixed:"Mixed",due:"Due",installment:"Installment",combo:"Combo"};function O(){return`
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { background: #fff; font-family: 'Roboto', 'Noto Sans Bengali', Arial, sans-serif; color: #111827; }
    .page {
      position: relative; width: ${g}px; height: ${u}px;
      padding: 48px 52px 44px; background: #fff; overflow: hidden;
    }
    .brand { display: flex; align-items: flex-start; gap: 18px; border-bottom: 2px solid #111827; padding-bottom: 16px; }
    .brand img { height: 62px; width: auto; max-width: 170px; object-fit: contain; }
    .brand-info { flex: 1; min-width: 0; }
    .brand-name { font-size: 24px; font-weight: 700; letter-spacing: .3px; line-height: 1.2; }
    .brand-line { font-size: 11.5px; color: #4b5563; margin-top: 2px; }
    .doc-title { text-align: right; }
    .doc-title h2 { font-size: 20px; font-weight: 700; letter-spacing: 2px; color: #111827; }
    .doc-title p { font-size: 11.5px; color: #4b5563; margin-top: 3px; }
    .meta { display: flex; gap: 24px; margin-top: 20px; }
    .meta-box { flex: 1; border: 1px solid #e5e7eb; border-radius: 6px; padding: 12px 14px; }
    .meta-box h4 { font-size: 10px; letter-spacing: 1.2px; text-transform: uppercase; color: #6b7280; margin-bottom: 6px; }
    .meta-row { display: flex; justify-content: space-between; gap: 12px; font-size: 12px; margin: 3px 0; }
    .meta-row span:first-child { color: #6b7280; }
    .meta-row span:last-child { font-weight: 600; text-align: right; }
    table { width: 100%; border-collapse: collapse; margin-top: 20px; table-layout: fixed; }
    thead th {
      background: #111827; color: #fff; font-size: 11px; letter-spacing: .6px; text-transform: uppercase;
      padding: 9px 10px; text-align: left; font-weight: 600;
    }
    tbody td { font-size: 12px; padding: 9px 10px; border-bottom: 1px solid #e5e7eb; vertical-align: top; word-break: break-word; }
    .r { text-align: right; }
    .c { text-align: center; }
    .item-name { font-weight: 600; font-size: 12.5px; line-height: 1.35; }
    .item-sub { font-size: 10.5px; color: #6b7280; margin-top: 2px; }
    .totals { margin-top: 18px; display: flex; justify-content: flex-end; }
    .totals-inner { width: 320px; }
    .t-row { display: flex; justify-content: space-between; font-size: 12.5px; padding: 5px 0; }
    .t-row.sep { border-top: 1px solid #e5e7eb; }
    .t-row.grand { border-top: 2px solid #111827; margin-top: 4px; padding-top: 8px; font-size: 15px; font-weight: 700; }
    .t-row.due { font-weight: 700; }
    .footer {
      position: absolute; left: 52px; right: 52px; bottom: 30px;
      border-top: 1px solid #e5e7eb; padding-top: 10px; text-align: center;
    }
    .footer .thanks { font-size: 12.5px; font-weight: 600; }
    .footer .bn { font-size: 12px; margin-top: 2px; }
    .footer .contact { font-size: 10.5px; color: #6b7280; margin-top: 4px; }
    .pageno { position: absolute; right: 52px; bottom: 12px; font-size: 10px; color: #9ca3af; }
  `}function L(t,n){const o=[];t.addressLines.length&&o.push(a(t.addressLines.join(", ")));const i=[t.phone1,t.phone2].filter(Boolean).join(", ");return i&&o.push(`Tel: ${a(i)}`),t.email&&o.push(`Email: ${a(t.email)}`),t.website&&o.push(a(t.website)),t.legalLine&&o.push(a(t.legalLine)),`
    <div class="brand">
      ${t.logoUrl?`<img src="${a(t.logoUrl)}" alt="" />`:""}
      <div class="brand-info">
        <div class="brand-name">${a(t.displayName||"Invoice")}</div>
        ${o.map(s=>`<div class="brand-line">${s}</div>`).join("")}
      </div>
      <div class="doc-title">
        <h2>INVOICE</h2>
        <p>${a(n.invoiceNo)}</p>
        <p>${a(D(n.createdAt||n.date))}</p>
      </div>
    </div>
  `}function z(t){return`
    <div class="meta">
      <div class="meta-box">
        <h4>Bill To</h4>
        <div class="meta-row"><span>Customer</span><span>${a(t.customerName||"Walk-in Customer")}</span></div>
        ${t.customerPhone?`<div class="meta-row"><span>Phone</span><span>${a(t.customerPhone)}</span></div>`:""}
      </div>
      <div class="meta-box">
        <h4>Invoice Details</h4>
        <div class="meta-row"><span>Invoice No</span><span>${a(t.invoiceNo)}</span></div>
        <div class="meta-row"><span>Date &amp; Time</span><span>${a(D(t.createdAt||t.date))}</span></div>
        <div class="meta-row"><span>Payment</span><span>${a(I[t.paymentMethod]||t.paymentMethod)}</span></div>
      </div>
    </div>
  `}function N(){return`
    <colgroup>
      <col style="width:44px" /><col /><col style="width:60px" />
      <col style="width:100px" /><col style="width:96px" /><col style="width:110px" />
    </colgroup>
    <thead>
      <tr>
        <th class="c">#</th><th>Description</th><th class="c">Qty</th>
        <th class="r">Unit Price</th><th class="r">Discount</th><th class="r">Line Total</th>
      </tr>
    </thead>
  `}function C(t,n){const o=[];t.imei&&o.push(`IMEI: ${a(t.imei)}`),t.serial&&o.push(`S/N: ${a(t.serial)}`);const i=t.isExtraLine&&t.extraLineLabel||t.name;return`
    <tr>
      <td class="c">${n+1}</td>
      <td>
        <div class="item-name">${a(i)}</div>
        ${o.length?`<div class="item-sub">${o.join(" &nbsp;•&nbsp; ")}</div>`:""}
      </td>
      <td class="c">${a(t.quantity)}</td>
      <td class="r">${a(p(t.price))}</td>
      <td class="r">${t.discount>0?`-${a(p(t.discount))}`:"—"}</td>
      <td class="r">${a(p(t.total))}</td>
    </tr>
  `}function j(t){const n=Number(t.totalDiscount||t.invoiceDiscount||0),o=Number(t.dueAmount)||0,i=typeof t.totalOutstanding=="number"?Math.max(t.totalOutstanding,o):null,s=i!==null?Math.max(i-o,0):null,c=Math.max(Number(t.changeAmount)||0,0),m=Math.max(Number(t.customerPaid)||0,Number(t.paidAmount)+c);return`
    <div class="totals">
      <div class="totals-inner">
        <div class="t-row"><span>Subtotal</span><span>${a(p(t.subtotal))}</span></div>
        ${n>0?`<div class="t-row"><span>Discount</span><span>-${a(p(n))}</span></div>`:""}
        ${t.returnedValue?`<div class="t-row"><span>Returned</span><span>-${a(p(t.returnedValue))}</span></div>`:""}
        <div class="t-row grand"><span>Invoice Total</span><span>${a(p(t.total))}</span></div>
        ${c>0?`<div class="t-row sep"><span>Cash Received</span><span>${a(p(m))}</span></div>`:""}
        <div class="t-row${c>0?"":" sep"}"><span>Paid Amount</span><span>${a(p(t.paidAmount))}</span></div>
        ${c>0?`<div class="t-row"><span>Change Returned</span><span>${a(p(c))}</span></div>`:""}
        <div class="t-row due"><span>Due (This Invoice)</span><span>${a(p(o))}</span></div>
        ${s!==null?`<div class="t-row"><span>Previous Due</span><span>${a(p(s))}</span></div>`:""}
        ${i!==null?`<div class="t-row due sep"><span>Total Outstanding</span><span>${a(p(i))}</span></div>`:""}
        <div class="t-row sep"><span>Payment Method</span><span>${a(I[t.paymentMethod]||t.paymentMethod)}</span></div>
      </div>
    </div>
  `}function M(t){const n=[t.addressLines.join(", "),[t.phone1,t.phone2].filter(Boolean).join(", "),t.email].filter(Boolean).map(a).join("  |  ");return`
    <div class="footer">
      <div class="thanks">Thank you for your purchase. Please visit us again.</div>
      <div class="bn">Thank you, please come again.</div>
      ${(t.footerLines||[]).map(o=>`<div class="bn">${a(o)}</div>`).join("")}
      ${n?`<div class="contact">${n}</div>`:""}
    </div>
  `}function X(t,n){return`<!DOCTYPE html><html><head><meta charset="utf-8" />
  <title>Invoice ${a(t.invoiceNo)}</title>
  <style>${O()}
    @page { size: A4 portrait; margin: 0; }
  </style></head>
  <body>
    <div class="page" id="measure-page">
      ${L(n,t)}
      ${z(t)}
      <table id="measure-table">${N()}<tbody>
        ${t.items.map((o,i)=>C(o,i)).join("")}
      </tbody></table>
      <div id="measure-totals">${j(t)}</div>
      ${M(n)}
    </div>
  </body></html>`}async function st(t,n,o="pdf"){const i=document.createElement("iframe");i.style.cssText=`position:fixed;left:-10000px;top:0;border:0;background:#fff;width:${g}px;height:${u}px;`,document.body.appendChild(i);try{const s=i.contentDocument;s.open(),s.write(X(t,n)),s.close(),await new Promise(e=>setTimeout(e,350));try{await s.fonts?.ready,await Promise.all(Array.from(s.images).map(e=>e.complete?Promise.resolve():new Promise(l=>{e.onload=e.onerror=()=>l(null)})))}catch{}const c=s.getElementById("measure-page"),m=s.getElementById("measure-table"),H=s.getElementById("measure-totals"),S=m.getBoundingClientRect().top-c.getBoundingClientRect().top,T=m.tHead.getBoundingClientRect().height,f=Array.from(m.tBodies[0].rows).map(e=>e.getBoundingClientRect().height),v=H.getBoundingClientRect().height,P=u-96,E=P-S-T,x=P-110-T,r=[];let h=[],b=0,A=E;f.forEach((e,l)=>{b+e>A&&h.length>0&&(r.push(h),h=[],b=0,A=x),h.push(l),b+=e}),r.push(h);const B=e=>e===0?E:x,w=e=>e.reduce((l,d)=>l+f[d],0);let V=0;for(;w(r[r.length-1])+v+24>B(r.length-1)&&V++<500;){const e=r[r.length-1];if(e.length<=1){r.push([]);break}const d=[e.pop()];for(;e.length>1&&w(d)+f[e[e.length-1]]+v+24<=x&&w(e)+v+24>B(r.length-1);)d.unshift(e.pop());r.push(d)}const F=r[r.length-1].length===0,_=r.length,W=`
      <div class="brand" style="padding-bottom:10px">
        <div class="brand-info">
          <div class="brand-name" style="font-size:18px">${a(n.displayName||"Invoice")}</div>
        </div>
        <div class="doc-title"><p>Invoice ${a(t.invoiceNo)} — continued</p></div>
      </div>`,q=r.map((e,l)=>{const d=l===_-1,Y=l===0?`${L(n,t)}${z(t)}`:W,J=e.map(R=>C(t.items[R],R)).join(""),Q=e.length>0||!F&&d?`<table${l>0?' style="margin-top:14px"':""}>${N()}<tbody>${J}</tbody></table>`:"";return`<div class="page">
          ${Y}
          ${Q}
          ${d?j(t):""}
          ${M(n)}
          <div class="pageno">Page ${l+1} of ${_}</div>
        </div>`}).join("");s.open(),s.write(`<!DOCTYPE html><html><head><meta charset="utf-8" /><style>${O()}
      @page { size: A4 portrait; margin: 0; }
      .page { break-after: page; } .page:last-child { break-after: auto; }
    </style></head><body>${q}</body></html>`),s.close(),await new Promise(e=>setTimeout(e,300));try{await s.fonts?.ready,await Promise.all(Array.from(s.images).map(e=>e.complete?Promise.resolve():new Promise(l=>{e.onload=e.onerror=()=>l(null)})))}catch{}if(o==="print")return i.contentWindow.focus(),K(i.contentWindow),s.querySelectorAll(".page").length;const[{default:U},{default:G}]=await Promise.all([k(()=>import("./html2canvas.esm-BfxBtG_O.js"),[]),k(()=>import("./pdf-BBzSz8WY.js").then(e=>e.j),[])]),$=new G({orientation:"portrait",unit:"mm",format:"a4",compress:!0}),y=Array.from(s.querySelectorAll(".page"));for(let e=0;e<y.length;e++){const l=await U(y[e],{scale:2,backgroundColor:"#ffffff",useCORS:!0,width:g,height:u,windowWidth:g,windowHeight:u});e>0&&$.addPage("a4","portrait"),$.addImage(l.toDataURL("image/jpeg",.95),"JPEG",0,0,210,297,void 0,"FAST")}return $.save(`Invoice-${t.invoiceNo}.pdf`),y.length}finally{o==="print"?setTimeout(()=>i.remove(),5*60*1e3):i.remove()}}export{X as buildA4InvoiceHtml,st as renderA4Invoice};
