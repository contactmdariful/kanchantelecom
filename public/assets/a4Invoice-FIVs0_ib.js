import{_ as I}from"./pdf-BBzSz8WY.js";import{f as O,h as r}from"./datetime-IUbcbT9x.js";const u=794,h=1123,a=t=>String(t??"").replace(/[&<>"']/g,n=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"})[n]),R={cash:"Cash",mobile_banking:"Mobile Banking",bank:"Bank Transfer",mixed:"Mixed",due:"Due",installment:"Installment",combo:"Combo"};function C(){return`
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { background: #fff; font-family: 'Roboto', 'Noto Sans Bengali', Arial, sans-serif; color: #111827; }
    .page {
      position: relative; width: ${u}px; height: ${h}px;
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
  `}function N(t,n){const s=[];t.addressLines.length&&s.push(a(t.addressLines.join(", ")));const o=[t.phone1,t.phone2].filter(Boolean).join(", ");return o&&s.push(`Tel: ${a(o)}`),t.email&&s.push(`Email: ${a(t.email)}`),t.website&&s.push(a(t.website)),`
    <div class="brand">
      ${t.logoUrl?`<img src="${a(t.logoUrl)}" alt="" />`:""}
      <div class="brand-info">
        <div class="brand-name">${a(t.displayName||"Invoice")}</div>
        ${s.map(c=>`<div class="brand-line">${c}</div>`).join("")}
      </div>
      <div class="doc-title">
        <h2>INVOICE</h2>
        <p>${a(n.invoiceNo)}</p>
        <p>${a(O(n.createdAt||n.date))}</p>
      </div>
    </div>
  `}function k(t){return`
    <div class="meta">
      <div class="meta-box">
        <h4>Bill To</h4>
        <div class="meta-row"><span>Customer</span><span>${a(t.customerName||"Walk-in Customer")}</span></div>
        ${t.customerPhone?`<div class="meta-row"><span>Phone</span><span>${a(t.customerPhone)}</span></div>`:""}
      </div>
      <div class="meta-box">
        <h4>Invoice Details</h4>
        <div class="meta-row"><span>Invoice No</span><span>${a(t.invoiceNo)}</span></div>
        <div class="meta-row"><span>Date &amp; Time</span><span>${a(O(t.createdAt||t.date))}</span></div>
        <div class="meta-row"><span>Payment</span><span>${a(R[t.paymentMethod]||t.paymentMethod)}</span></div>
      </div>
    </div>
  `}function z(){return`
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
  `}function L(t,n){const s=[];t.imei&&s.push(`IMEI: ${a(t.imei)}`),t.serial&&s.push(`S/N: ${a(t.serial)}`);const o=t.isExtraLine&&t.extraLineLabel||t.name;return`
    <tr>
      <td class="c">${n+1}</td>
      <td>
        <div class="item-name">${a(o)}</div>
        ${s.length?`<div class="item-sub">${s.join(" &nbsp;•&nbsp; ")}</div>`:""}
      </td>
      <td class="c">${a(t.quantity)}</td>
      <td class="r">${a(r(t.price))}</td>
      <td class="r">${t.discount>0?`-${a(r(t.discount))}`:"—"}</td>
      <td class="r">${a(r(t.total))}</td>
    </tr>
  `}function j(t){const n=Number(t.totalDiscount||t.invoiceDiscount||0),s=Number(t.dueAmount)||0,o=typeof t.totalOutstanding=="number"?Math.max(t.totalOutstanding,s):null,c=o!==null?Math.max(o-s,0):null,p=Math.max(Number(t.changeAmount)||0,0),g=Math.max(Number(t.customerPaid)||0,Number(t.paidAmount)+p);return`
    <div class="totals">
      <div class="totals-inner">
        <div class="t-row"><span>Subtotal</span><span>${a(r(t.subtotal))}</span></div>
        ${n>0?`<div class="t-row"><span>Discount</span><span>-${a(r(n))}</span></div>`:""}
        <div class="t-row grand"><span>Invoice Total</span><span>${a(r(t.total))}</span></div>
        ${p>0?`<div class="t-row sep"><span>Cash Received</span><span>${a(r(g))}</span></div>`:""}
        <div class="t-row${p>0?"":" sep"}"><span>Paid Amount</span><span>${a(r(t.paidAmount))}</span></div>
        ${p>0?`<div class="t-row"><span>Change Returned</span><span>${a(r(p))}</span></div>`:""}
        <div class="t-row due"><span>Due (This Invoice)</span><span>${a(r(s))}</span></div>
        ${c!==null?`<div class="t-row"><span>Previous Due</span><span>${a(r(c))}</span></div>`:""}
        ${o!==null?`<div class="t-row due sep"><span>Total Outstanding</span><span>${a(r(o))}</span></div>`:""}
        <div class="t-row sep"><span>Payment Method</span><span>${a(R[t.paymentMethod]||t.paymentMethod)}</span></div>
      </div>
    </div>
  `}function M(t){const n=[t.addressLines.join(", "),[t.phone1,t.phone2].filter(Boolean).join(", "),t.email].filter(Boolean).map(a).join("  |  ");return`
    <div class="footer">
      <div class="thanks">Thank you for your purchase. Please visit us again.</div>
      <div class="bn">ধন্যবাদ, আবার আসবেন।</div>
      ${n?`<div class="contact">${n}</div>`:""}
    </div>
  `}function Q(t,n){return`<!DOCTYPE html><html><head><meta charset="utf-8" />
  <title>Invoice ${a(t.invoiceNo)}</title>
  <style>${C()}
    @page { size: A4 portrait; margin: 0; }
  </style></head>
  <body>
    <div class="page" id="measure-page">
      ${N(n,t)}
      ${k(t)}
      <table id="measure-table">${z()}<tbody>
        ${t.items.map((s,o)=>L(s,o)).join("")}
      </tbody></table>
      <div id="measure-totals">${j(t)}</div>
      ${M(n)}
    </div>
  </body></html>`}async function et(t,n){const s=document.createElement("iframe");s.style.cssText=`position:fixed;left:-10000px;top:0;border:0;background:#fff;width:${u}px;height:${h}px;`,document.body.appendChild(s);try{const o=s.contentDocument;o.open(),o.write(Q(t,n)),o.close(),await new Promise(e=>setTimeout(e,350));try{await o.fonts?.ready,await Promise.all(Array.from(o.images).map(e=>e.complete?Promise.resolve():new Promise(i=>{e.onload=e.onerror=()=>i(null)})))}catch{}const c=o.getElementById("measure-page"),p=o.getElementById("measure-table"),g=o.getElementById("measure-totals"),H=p.getBoundingClientRect().top-c.getBoundingClientRect().top,P=p.tHead.getBoundingClientRect().height,f=Array.from(p.tBodies[0].rows).map(e=>e.getBoundingClientRect().height),v=g.getBoundingClientRect().height,T=h-96,E=T-H-P,x=T-110-P,l=[];let m=[],b=0,A=E;f.forEach((e,i)=>{b+e>A&&m.length>0&&(l.push(m),m=[],b=0,A=x),m.push(i),b+=e}),l.push(m);const B=e=>e===0?E:x,w=e=>e.reduce((i,d)=>i+f[d],0);let S=0;for(;w(l[l.length-1])+v+24>B(l.length-1)&&S++<500;){const e=l[l.length-1];if(e.length<=1){l.push([]);break}const d=[e.pop()];for(;e.length>1&&w(d)+f[e[e.length-1]]+v+24<=x&&w(e)+v+24>B(l.length-1);)d.unshift(e.pop());l.push(d)}const V=l[l.length-1].length===0,_=l.length,F=`
      <div class="brand" style="padding-bottom:10px">
        <div class="brand-info">
          <div class="brand-name" style="font-size:18px">${a(n.displayName||"Invoice")}</div>
        </div>
        <div class="doc-title"><p>Invoice ${a(t.invoiceNo)} — continued</p></div>
      </div>`,U=l.map((e,i)=>{const d=i===_-1,W=i===0?`${N(n,t)}${k(t)}`:F,Y=e.map(D=>L(t.items[D],D)).join(""),J=e.length>0||!V&&d?`<table${i>0?' style="margin-top:14px"':""}>${z()}<tbody>${Y}</tbody></table>`:"";return`<div class="page">
          ${W}
          ${J}
          ${d?j(t):""}
          ${M(n)}
          <div class="pageno">Page ${i+1} of ${_}</div>
        </div>`}).join("");o.open(),o.write(`<!DOCTYPE html><html><head><meta charset="utf-8" /><style>${C()}</style></head><body>${U}</body></html>`),o.close(),await new Promise(e=>setTimeout(e,300));try{await o.fonts?.ready,await Promise.all(Array.from(o.images).map(e=>e.complete?Promise.resolve():new Promise(i=>{e.onload=e.onerror=()=>i(null)})))}catch{}const[{default:q},{default:G}]=await Promise.all([I(()=>import("./html2canvas.esm-BfxBtG_O.js"),[]),I(()=>import("./pdf-BBzSz8WY.js").then(e=>e.j),[])]),$=new G({orientation:"portrait",unit:"mm",format:"a4",compress:!0}),y=Array.from(o.querySelectorAll(".page"));for(let e=0;e<y.length;e++){const i=await q(y[e],{scale:2,backgroundColor:"#ffffff",useCORS:!0,width:u,height:h,windowWidth:u,windowHeight:h});e>0&&$.addPage("a4","portrait"),$.addImage(i.toDataURL("image/jpeg",.95),"JPEG",0,0,210,297,void 0,"FAST")}return $.save(`Invoice-${t.invoiceNo}.pdf`),y.length}finally{document.body.removeChild(s)}}export{Q as buildA4InvoiceHtml,et as downloadA4InvoicePdf};
