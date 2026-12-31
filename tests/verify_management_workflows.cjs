const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const tick=()=>new Promise(r=>setImmediate(r));
function setup(script,role='admin'){
 const nodes=new Map(),responses=new Map(),calls=[],alerts=[],events=new Map(),timers=[],state={reloads:0,decision:{confirmed:true,value:'CI reason'}};
 function node(id){
  if(!nodes.has(id)){
   const cls=new Set(),listeners=new Map();
   const e={id,value:'',innerHTML:'',innerText:'',textContent:'',className:'',checked:false,disabled:false,style:{},dataset:{},attrs:{},fields:{},classList:{contains:k=>cls.has(k),add:(...x)=>x.forEach(k=>cls.add(k)),remove:(...x)=>x.forEach(k=>cls.delete(k)),toggle(k,on){if(on===undefined)on=!cls.has(k);on?cls.add(k):cls.delete(k);return on}},focus(){this.focused=true},reset(){this.didReset=true},remove(){this.removed=true},querySelector:s=>node(id+' '+s),setAttribute(k,v){this.attrs[k]=v},addEventListener(k,fn,opt){listeners.set(k,[fn,opt])},removeEventListener(k){listeners.delete(k)},fire(k){const l=listeners.get(k);if(l){if(l[1]?.once)listeners.delete(k);l[0].call(this)}}};
   nodes.set(id,e);
  }return nodes.get(id);
 }
 const modal=e=>({show(){e.shown=true},hide(){e.shown=false;e.fire('hidden.bs.modal')}});
 function Modal(e){return modal(e)}Modal.getOrCreateInstance=modal;
 const location={search:'',href:'',reload(){state.reloads++}};
 const storage=new Map(),list=new Map(),window={SMART_LAYOUT_BASE:'http://fixture.invalid',location,refreshSmartNotices(){state.refreshed=true}};
 class FormData{constructor(form){this.data={...form?.fields}}append(k,v){this.data[k]=String(v)}}
 const context=vm.createContext({window,location,document:{getElementById:node,querySelector:s=>s.includes('smart-user-role')?{content:role}:s.includes('smart-base-url')?{content:'http://fixture.invalid'}:null,querySelectorAll:s=>list.get(s)||[],addEventListener:(k,fn)=>events.set(k,fn)},bootstrap:{Modal,Toast:class{constructor(e){this.e=e}show(){this.e.shown=true}},Tab:{getOrCreateInstance:modal}},showCustomAlert:(...a)=>alerts.push(a),showCustomActionDialog:async()=>state.decision,localStorage:{setItem:(k,v)=>storage.set(k,v)},FormData,URLSearchParams,console:{log(){},error(){},warn(){}},setTimeout:(f,m)=>{timers.push(f);return timers.length},clearTimeout(){},fetch:async(url,o={})=>{const u=new URL(url);const call={route:u.pathname,query:u.search,body:typeof o.body==='string'?JSON.parse(o.body):o.body?.data};calls.push(call);let r=responses.get(u.pathname);if(typeof r==='function')r=await r(call);if(r instanceof Error)throw r;return {ok:r?.ok!==false,status:r?.ok===false?500:200,json:async()=>r||{success:true,orders:[],logs:[],requests:[],reservations:[],current_page:1,total_pages:1,total_records:0}}}});
 const filename=path.resolve(__dirname,'../web_pos/public/js/'+script+'.js');vm.runInContext(fs.readFileSync(filename,'utf8'),context,{filename});
 const run=s=>vm.runInContext(s,context),res=(r,d)=>responses.set(r,d);
 return {run,node,res,calls,alerts,state,events,storage,list,context,location,timers};
}
async function staff(){
 const f=setup('staff'),{run,node,res,calls,state,alerts}=f;
 f.events.get('DOMContentLoaded')();
 run('openStaffModal()');assert.equal(node('staff-password').required,true);
 node('staff-password').type='password';node('staff-pwd-toggle').fire('click');assert.equal(node('staff-password').type,'text');node('staff-pwd-toggle').fire('click');assert.equal(node('staff-password').type,'password');
 run('openStaffModal({id:7,status:1,fullname:"Fixture",username:"staff",role:"cashier",branch_id:2,is_shift_lead:1})');assert.equal(node('staff-password').required,false);assert.equal(node('staff-is-shift-lead').checked,true);
 node('staff-role').value='manager';run('toggleShiftLeadOption()');assert.equal(node('staff-is-shift-lead').checked,false);
 const form=node('staffForm');form.fields={id:'7'};node('staff-branch').disabled=true;node('staff-branch').value='2';f.context.ev={target:form,preventDefault(){}};
 res('/staff/save',{success:false,message:'Duplicate'});await run('submitStaffForm(ev)');assert.match(alerts.at(-1)[0],/Duplicate/);assert.equal(calls.at(-1).body.branch_id,'2');
 res('/staff/save',Error('offline'));await run('submitStaffForm(ev)');assert.match(alerts.at(-1)[0],/Không thể kết nối/);
 res('/staff/save',{success:true,message:'Saved'});await run('submitStaffForm(ev)');assert.equal(node('staffFormModal').shown,false);alerts.at(-1)[3]();assert.equal(state.reloads,1);
 state.decision={confirmed:false};const before=calls.length;await run('toggleStaffStatus(7,"Fixture",1)');assert.equal(calls.length,before);
 state.decision={confirmed:true,value:''};res('/staff/toggleStatus',{success:false,message:'Denied'});await run('toggleStaffStatus(7,"Fixture",1)');assert.equal(calls.at(-1).body.status,'0');assert.match(alerts.at(-1)[0],/Denied/);
 res('/staff/toggleStatus',{success:true});await run('toggleStaffStatus(7,"Fixture",0)');assert.equal(calls.at(-1).body.status,'1');assert.equal(state.reloads,2);
 node('log-filter-from').value='2026-12-31';node('log-filter-to').value='2026-12-01';await run('filterAuditLogs()');assert.match(node('audit-logs-tbody').innerHTML,/Ngày bắt đầu/);
 node('log-filter-to').value='2026-12-31';node('log-filter-keyword').value=' Test ';
 res('/staff/filterLogs',{success:true,logs:[{actor_name:'<Fixture>',severity:'danger',summary:'<script>',module:'ORDER'},{actor_name:'Second',severity:'warning'},{actor_name:'Third',severity:'invalid'}]});await run('filterAuditLogs()');assert.match(node('audit-logs-tbody').innerHTML,/&lt;script&gt;/);assert.match(node('audit-logs-tbody').innerHTML,/Nhạy cảm/);assert.match(node('audit-logs-tbody').innerHTML,/Bình thường/);assert.match(calls.at(-1).query,/keyword=Test/);
 res('/staff/filterLogs',{success:true,logs:[]});run('resetAuditFilter()');await tick();assert.match(node('audit-logs-tbody').innerHTML,/Không tìm thấy/);
 res('/staff/filterLogs',{success:false,message:'Test outage'});await run('filterAuditLogs()');assert.match(node('audit-logs-tbody').innerHTML,/Test outage/);
 run('openBranchModal();openBranchModal({id:3,branch_code:"T03",branch_name:"Fixture",status:1})');assert.equal(node('branch-code').value,'T03');f.context.ev.target=node('branchForm');
 res('/staff/saveBranch',{success:false,message:'Conflict'});await run('submitBranchForm(ev)');assert.match(node('branch-form-error').textContent,/Conflict/);assert.equal(node('branchForm [type="submit"]').disabled,false);
 res('/staff/saveBranch',{success:true});await run('submitBranchForm(ev)');assert.equal(node('branchFormModal').shown,false);assert.equal(state.reloads,3);
}
async function layout(){
 const f=setup('layout'),{run,node,res,calls,state,storage}=f;
 f.events.get('DOMContentLoaded')();
 run('showCustomAlert("msg","title","success")');assert.match(node('saas-modal-icon').innerHTML,/circle-check/);node('saas-alert-ok-btn').onclick();assert.equal(node('globalSaasModal').shown,false);
 let p=run('showCustomActionDialog({title:"Reason",inputLabel:"Reason",required:true})');node('saas-action-confirm-btn').onclick();assert.ok(node('saas-modal-input').classList.contains('is-invalid'));node('saas-modal-input').value='  reason  ';node('saas-action-confirm-btn').onclick();assert.equal((await p).value,'reason');
 p=run('showCustomActionDialog({title:"Cancel"})');node('globalSaasModal').fire('hidden.bs.modal');assert.equal((await p).confirmed,false);
 f.context.sel=node('select');f.context.sel.value='2';f.context.sel.dataset={scope:'working',current:'1'};
 // Use actual modal, confirm selection manually.
 p=run('handleGlobalBranchChange(sel)');node('globalSaasModal').fire('hidden.bs.modal');await p;assert.equal(f.context.sel.value,'1');assert.equal(calls.length,0);
 f.context.sel.value='2';res('/staff/switchBranch',{success:true});p=run('handleGlobalBranchChange(sel)');node('saas-action-confirm-btn').onclick();await p;assert.equal(storage.get('pos_selected_branch'),'2');assert.equal(state.reloads,1);assert.equal(calls.at(-1).body.scope,'working');
 f.context.sel.value='0';f.context.sel.dataset.scope='report';res('/staff/switchBranch',{success:false,message:'Bad branch'});await run('handleGlobalBranchChange(sel)');assert.match(node('saas-modal-message').textContent,/Bad branch/);assert.equal(f.context.sel.disabled,false);
 res('/staff/switchBranch',Error('offline'));await run('handleGlobalBranchChange(sel)');assert.match(node('saas-modal-message').textContent,/Vui lòng thử lại/);
}
async function orders(){
 const f=setup('order-manage'),{run,node,res,calls,state}=f;f.events.get('DOMContentLoaded')();await tick();
 run('renderPagination(5,12,120)');assert.match(node('om-pagination-list').innerHTML,/\.\.\./);assert.match(node('om-pagination-list').innerHTML,/loadOrders\(12\)/);
 run('renderPagination(1,1,1)');assert.equal(node('om-pagination-list').innerHTML,'');
 node('om-date-from').value='2026-12-01';node('om-date-to').value='2026-12-31';run('onCustomDateChange();exportOrdersExcel()');await tick();assert.match(f.location.href,/date_preset=CUSTOM/);
 run('openCancelOrderModal(7,"HD-7")');await run('submitCancelOrder()');assert.match(node('cancel-inline-error').textContent,/lý do/);
 node('cancel-reason-input').value='Cancelled';await run('submitCancelOrder()');assert.match(node('cancel-inline-error').textContent,/tồn kho/);
 node('cancel-stock-action').value='waste';res('/orderManage/cancelOrder',{success:false,message:'Already refunded'});await run('submitCancelOrder()');assert.match(node('cancel-inline-error').textContent,/Already refunded/);assert.equal(node('cancel-submit').disabled,false);
 res('/orderManage/cancelOrder',{success:true,message:'Cancelled'});await run('submitCancelOrder()');await tick();assert.equal(calls.find(x=>x.route==='/orderManage/cancelOrder').body.stock_action,'waste');
 await run('reviewCancelRequest(9,"approved")');assert.equal(node('approve-request-id').value,9);await run('submitCancelApproval()');assert.match(node('approve-inline-error').textContent,/tồn kho/);
 node('approve-stock-action').value='restore';res('/orderManage/reviewCancelRequest',{success:false,message:'Conflict'});await run('submitCancelApproval()');assert.match(node('approve-inline-error').textContent,/Conflict/);
 res('/orderManage/reviewCancelRequest',{success:true,message:'Approved'});await run('submitCancelApproval()');await tick();assert.equal(calls.filter(x=>x.route==='/orderManage/reviewCancelRequest').at(-1).body.stock_action,'restore');
 state.decision={confirmed:false};let n=calls.length;await run('reviewCancelRequest(10,"rejected")');assert.equal(calls.length,n);
 state.decision={confirmed:true,value:'Rejected reason'};await run('reviewCancelRequest(10,"rejected")');await tick();assert.equal(calls.filter(x=>x.route==='/orderManage/reviewCancelRequest').at(-1).body.review_reason,'Rejected reason');
 for(const [route,expr] of [['cancelReservationDirect','openReservationCancel(7,"Customer")'],['reviewReservationCancelRequest','reviewReservationCancel(7,"rejected")']]){
   res('/orderManage/'+route,Error('offline'));await run(expr);await tick();assert.match(node('omToastMsg').innerHTML,/Không thể kết nối/);
   res('/orderManage/'+route,{success:true,message:'Done'});await run(expr);await tick();assert.match(node('omToastMsg').innerHTML,/Done/);
 }
 res('/orderManage/getOrders',{success:false});run('loadOrders(1)');await tick();assert.match(node('om-orders-tbody').innerHTML,/Không thể tải/);
 const cashier=setup('order-manage','cashier');cashier.events.get('DOMContentLoaded')();await tick();cashier.run('openCancelOrderModal(7,"HD-7")');cashier.node('cancel-reason-input').value='Cancel';await cashier.run('submitCancelOrder()');await tick();assert.ok(cashier.calls.some(x=>x.route==='/orderManage/requestCancel'));await cashier.run('openReservationCancel(1,"Customer")');await tick();assert.ok(cashier.calls.some(x=>x.route==='/orderManage/requestReservationCancel'));
}
(async()=>{for(const fn of [staff,layout,orders]){await fn();console.log('PASS management '+fn.name)}})().catch(e=>{console.error(e);process.exitCode=1});
