function i(t){if(t==null||t==="")return"—";const n=Number(t);if(!Number.isFinite(n)||n<0)return"—";const r=String(Math.trunc(n));return r.length<2?r.padStart(2,"0"):r}export{i as f};
