import{J as r}from"./JsBarcode-Cd7QQMJi.js";const t=e=>String(e??"").replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;");function o(e){const i=document.createElementNS("http://www.w3.org/2000/svg","svg");try{r(i,e,{format:"CODE128",width:2,height:60,displayValue:!1,margin:0,marginLeft:12,marginRight:12})}catch{return""}return i.setAttribute("preserveAspectRatio","none"),i.setAttribute("width","100%"),i.setAttribute("height","100%"),i.setAttribute("shape-rendering","crispEdges"),i.outerHTML}function s(e){const i=[e.imei?`IMEI: ${e.imei}`:"",e.serial&&e.serial!==e.imei?`S/N: ${e.serial}`:""].filter(Boolean);e.barcode&&e.barcode!==e.imei&&e.barcode!==e.serial&&i.unshift(e.barcode);const a=[e.productName,e.itemCode?`#${e.itemCode}`:""].filter(Boolean).join(" ");return`<div class="label">
    ${e.shopName?`<div class="line shop">${t(e.shopName)}</div>`:""}
    ${a?`<div class="line name">${t(a)}</div>`:""}
    <div class="bars">${o(e.barcode||"000000")}</div>
    ${i.map(n=>`<div class="line num">${t(n)}</div>`).join("")}
    ${e.note?`<div class="line num">${t(e.note)}</div>`:""}
    ${e.price!=null?`<div class="line price">৳${t(e.price.toLocaleString())}</div>`:""}
  </div>`}function d(e,i){return`<!DOCTYPE html><html><head><meta charset="utf-8"><title>Barcode Labels</title><style>
    @page { size: ${i.widthMm}mm ${i.heightMm}mm; margin: 0; }
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: Arial, sans-serif; color: #000; }
    .label { width: 100vw; height: calc(100vh - 1px); padding: 4vh 3vw; overflow: hidden;
      display: flex; flex-direction: column; align-items: center; text-align: center;
      break-inside: avoid; break-after: page; }
    .label:last-child { break-after: auto; }
    .line { width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; line-height: 1.15; flex: none; }
    .shop { font-size: min(8vh, 4.5vw); }
    .name { font-size: min(12vh, 6vw); font-weight: 700; }
    .bars { flex: 1 1 0; min-height: 0; width: 100%; margin: 1vh 0; }
    .bars svg { display: block; }
    .num { font-size: min(10vh, 5vw); font-family: monospace; }
    .price { font-size: min(14vh, 7vw); font-weight: 700; }
  </style></head><body>${e.map(s).join("")}</body></html>`}export{d as b};
