const fs=require('fs'),vm=require('vm'),assert=require('assert');
const body={innerHTML:''};
const document={querySelector(sel){return sel.includes('smart-base-url')?{content:'http://demo.local///'}:{content:'admin'}},getElementById(){return body},addEventListener(){}};
const ctx={document,window:{},console,URLSearchParams,Date,Number};
vm.createContext(ctx);
vm.runInContext(fs.readFileSync(require('path').join(__dirname,'../web_pos/public/js/order-manage.js'),'utf8'),ctx);
vm.runInContext("renderOrdersTable([{id:1,order_code:'HD1',order_status:'completed',payment_method:'cash',created_at:'2026-12-29 11:00:00',final_amount:30000,net_amount:30000}]);",ctx);
assert(body.innerHTML.includes('HD1'));assert(body.innerHTML.includes('Hủy đơn'));assert(!body.innerHTML.includes('undefined'));
console.log('PASS: order table renders without legacy OM_USER_ROLE global');
