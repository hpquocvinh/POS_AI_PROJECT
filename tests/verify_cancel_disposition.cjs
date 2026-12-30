const fs=require('fs'),path=require('path'),vm=require('vm'),assert=require('assert');
const nodes={};function el(id){return nodes[id]??={value:'',textContent:'',disabled:false,classList:{toggle(){}}};}
let calls=[],modalShown=0;
const ctx={console,document:{querySelector(sel){return sel.includes('smart-base-url')?{content:'http://test.local'}:{content:'admin'}},getElementById:el,addEventListener(){}},window:{},URLSearchParams,Date,Number,
bootstrap:{Modal:{getOrCreateInstance(){return {show(){modalShown++},hide(){}}}}},fetch:async(url,options)=>{calls.push({url,body:JSON.parse(options.body)});return{json:async()=>({success:true,message:'OK'})}}};
vm.createContext(ctx);
const source=fs.readFileSync(path.join(__dirname,'../web_pos/public/js/order-manage.js'),'utf8');
vm.runInContext(source,ctx);
vm.runInContext('loadOrders=()=>{};loadCancelRequests=()=>{};loadCancelledOrders=()=>{};showOmToast=()=>{};cancelOrderModal={hide(){},show(){}};',ctx);
(async()=>{
  el('cancel-order-id').value='7';el('cancel-reason-input').value='test';
  await vm.runInContext('submitCancelOrder()',ctx);
  assert.equal(calls.length,0);assert(el('cancel-inline-error').textContent.includes('tồn kho'));
  el('cancel-stock-action').value='waste';await vm.runInContext('submitCancelOrder()',ctx);
  assert.equal(calls[0].body.stock_action,'waste');assert(calls[0].url.endsWith('/cancelOrder'));
  await vm.runInContext("reviewCancelRequest(9,'approved')",ctx);assert.equal(modalShown,1);
  await vm.runInContext('submitCancelApproval()',ctx);assert.equal(calls.length,1);
  el('approve-stock-action').value='restore';await vm.runInContext('submitCancelApproval()',ctx);
  assert.equal(calls[1].body.stock_action,'restore');assert.equal(calls[1].body.request_id,9);assert.equal(calls[1].body.decision,'approved');
  console.log('PASS: cancel UI requires stock disposition for direct and approved requests');
})().catch(e=>{console.error(e);process.exitCode=1;});
