import{c as i,r as l,s as u,an as p}from"./index-DsfZDztJ.js";/**
 * @license lucide-react v0.462.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const w=i("PowerOff",[["path",{d:"M18.36 6.64A9 9 0 0 1 20.77 15",key:"dxknvb"}],["path",{d:"M6.16 6.16a9 9 0 1 0 12.68 12.68",key:"1x7qb5"}],["path",{d:"M12 2v4",key:"3427ic"}],["path",{d:"m2 2 20 20",key:"1ooewy"}]]);function y(){const[c,n]=l.useState(null);return{openShop:async r=>{n(r);const o=window.open("","_blank");o&&(o.opener=null);try{const{data:e,error:t}=await u.rpc("create_shop_impersonation",{p_shop_id:r,p_reason:null});if(t){o?.close(),p.error(t.message);return}const s=(Array.isArray(e)?e[0]:e)?.token;if(!s){o?.close(),p.error("Could not open this shop");return}const a=`/shop/impersonate/${encodeURIComponent(s)}`;o?o.location.href=a:window.location.assign(a)}finally{n(null)}},openingShopId:c}}export{w as P,y as u};
