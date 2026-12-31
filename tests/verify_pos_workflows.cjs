const assert=require('node:assert/strict'), fs=require('node:fs'), path=require('node:path'), vm=require('node:vm');
const src=path.resolve(__dirname,'../web_pos/public/js/pos.js');
const js=fs.readFileSync(src,'utf8');
const tick=()=>new Promise(r=>setImmediate(r));
const dateAt=mins=>{const d=new Date(Date.now()+mins*60000);return [d.getFullYear(),String(d.getMonth()+1).padStart(2,'0'),String(d.getDate()).padStart(2,'0')].join('-')+' '+String(d.getHours()).padStart(2,'0')+':'+String(d.getMinutes()).padStart(2,'0')};
function setup(role='admin'){
  const nodes=new Map(),lists=new Map(),singles=new Map(),responses=new Map(),requests=[],alerts=[],storage=new Map(),prints=[],timers=[];
  const winEvents=new Map();
  function node(id){
    if(!nodes.has(id)){
      const el={id,value:'',innerText:'',textContent:'',innerHTML:'',style:{},dataset:{},attrs:{},className:'',disabled:false,checked:false,options:[],selectedIndex:0,events:new Map(),
        querySelector(sel){return node(id+' '+sel)},querySelectorAll(sel){return lists.get(id+' '+sel)||[]},setAttribute(k,v){this.attrs[k]=String(v)},getAttribute(k){return this.attrs[k]??null},removeAttribute(k){delete this.attrs[k]},focus(){this.focused=true},remove(){this.removed=true},prepend(c){this.child=c},appendChild(c){this.child=c},addEventListener(k,cb,opt){this.events.set(k,[cb,opt])},
        fire(k){const x=this.events.get(k);if(x){if(x[1]?.once)this.events.delete(k);x[0]();}}};
      const cls=()=>new Set(el.className.split(/\s+/).filter(Boolean));
      el.classList={contains:k=>cls().has(k),add(...keys){el.className=[...new Set([...cls(),...keys])].join(' ')},remove(...keys){el.className=[...cls()].filter(k=>!keys.includes(k)).join(' ')},toggle(k,v){const on=v===undefined?!cls().has(k):v;on?this.add(k):this.remove(k);return on;}};
      nodes.set(id,el);
    }return nodes.get(id);
  }
  const modal=id=>({show(){node(id).classList.add('show')},hide(){node(id).classList.remove('show');node(id).fire('hidden.bs.modal')}});
  const window={POS_CONFIG:{baseUrl:'http://fixture.invalid',branchId:1,staffCode:'NV001',userRole:role},smartNotice:(...a)=>alerts.push(a),addEventListener(k,f){winEvents.set(k,f)},removeEventListener(k){winEvents.delete(k)},print(){prints.push(context.document.title);winEvents.get('afterprint')?.()}};
  const context=vm.createContext({window,queueMicrotask,document:{title:'POS',body:node('body'),getElementById:node,querySelector:s=>singles.get(s)||null,querySelectorAll:s=>lists.get(s)||[],createElement:()=>node('created-'+nodes.size),addEventListener(){}},bootstrap:{Tab:class{constructor(el){this.el=el}show(){this.el.classList.add('active')}}},sessionStorage:{getItem:k=>storage.get(k)||null,setItem:(k,v)=>storage.set(k,v),removeItem:k=>storage.delete(k)},localStorage:{getItem(){return null}},CSS:{escape:String},console:{log(){},warn(){},error(){}},setTimeout:(cb,ms)=>{timers.push({cb,ms});return timers.length},clearTimeout(){},fetch:async(url,o={})=>{const u=new URL(url);requests.push({route:u.pathname,query:u.search,body:o.body?JSON.parse(o.body):null});let r=responses.get(u.pathname);if(typeof r==='function')r=r(requests.at(-1));if(r instanceof Error)throw r;return {ok:r?.ok!==false,json:async()=>r||{success:true}};},modal});
  vm.runInContext(js,context,{filename:src});
  const run=s=>vm.runInContext(s,context),eq=(s,v)=>assert.equal(run(s),v,s);
  run(['shiftModal','customAlertModal','reservationManagerModal','cancelReserveModal','mergeTableModal','splitTableModal','registerCustomerModal','crmMemberModal','vatSettingModal','orderHistoryModal','reprintBillModal','checkoutModal','stickerPrintModal'].map(x=>x+'=modal("'+x+'")').join(';'));
  const res=(route,data)=>responses.set('/order/'+route,data);
  const val=(id,v)=>node(id).value=String(v);
  const last=()=>alerts.at(-1)?.[0]||'';
  return {run,eq,node,lists,singles,responses,res,val,last,requests,alerts,storage,prints,timers,modal,context};
}
async function shifts(){
  const f=setup(),{run,eq,node,res,val,storage,last,requests}=f;
  run('restoreShiftFromSession()');eq('isShiftOpened',false);
  storage.set('pos_active_shift','bad-json');run('restoreShiftFromSession()');eq('isShiftOpened',false);
  storage.set('pos_active_shift',JSON.stringify({shift_id:99,shiftName:'Old',cashierId:'NV001'}));run('restoreShiftFromSession()');eq('isShiftOpened',true);
  res('getShiftStatus',{success:true,has_open_shift:false});await run('checkOpenShiftFromDB()');eq('isShiftOpened',false);assert.equal(storage.size,0);assert.equal(node('shiftModal').getAttribute('data-bs-backdrop'),'static');
  const sel=node('shift-type-select');sel.options=[{text:'Ca Sáng (06:00)'}];sel.selectedIndex=0;sel.value='morning';
  run('confirmOpenShift()');assert.match(last(),/Mật khẩu/);
  val('shift-cashier-id','NV001');val('shift-cashier-pass','fixture');val('shift-initial-cash',100000);
  res('openShift',{success:false,message:'invalid credential'});run('confirmOpenShift()');await tick();eq('isShiftOpened',false);assert.match(last(),/invalid credential/);
  res('openShift',Error('offline'));run('confirmOpenShift()');await tick();assert.match(last(),/Lỗi kết nối/);
  res('openShift',{success:true,shift_id:7});run('confirmOpenShift()');await tick();eq('currentShiftInfo.shift_id',7);assert.equal(JSON.parse(storage.get('pos_active_shift')).initialCash,100000);assert.equal(requests.at(-1).body.shift_name,'Ca Sáng');
  const stats={total_revenue:'55000',offline_revenue:50000,online_revenue:5000,total_cash_sales:30000,total_bank_sales:20000,total_app_sales:5000,total_orders:3,total_cups:4,total_cakes:1};
  const active={success:true,has_open_shift:true,shift:{id:7,cashier_id:'NV001',shift_name:'Ca Sáng',shift_type:'morning',initial_cash:100000},stats,branch:{branch_name:'Fixture'},loyalty_settings:{vnd_per_point_earn:5000},vat_percent:7};
  res('getShiftStatus',active);res('checkShiftTimeout',{timeout:true,message:'Hết ca'});await run('checkOpenShiftFromDB()');await tick();eq('shiftStats.totalRevenue',55000);eq('currentVatPercent',7);assert.match(last(),/Hết ca/);assert.equal(node('btn-checkout').disabled,true);
  res('checkShiftTimeout',{timeout:false});run('checkShiftTimeoutStatus()');await tick();
  res('getShiftStatus',{...active,is_stale_shift:true});await run('checkOpenShiftFromDB()');await tick();eq('isStaleShift',true);assert.match(node('shift-stale-notice').textContent,/ngày trước/);assert.match(node('shift-payment-chart').innerHTML,/54.5%/);
  run('switchOrderType("takeaway")');assert.match(node('shift-stale-notice').textContent,/ngày trước/);assert.equal(node('shiftModal').dataset.shiftMode,'stale');
  run('activeOrders={1:[{qty:1}]};confirmCloseShift()');assert.match(last(),/chưa thanh toán/);
  run('activeOrders={};confirmCloseShift()');assert.match(last(),/tiền mặt thực tế/);
  for(const [value,label] of [[130000,'Khớp'],[131000,'Thừa'],[129000,'Thiếu']]){val('shift-ending-cash-actual',value);run('calculateShiftDifference()');assert.match(node('shift-cash-diff-display').innerText,new RegExp(label));}
  run('confirmCloseShift()');assert.match(last(),/CHÊNH LỆCH/);val('shift-cash-diff-reason','Test variance');val('shift-retained-cash-next',999999);run('confirmCloseShift()');assert.match(last(),/Vốn lẻ/);
  val('shift-retained-cash-next',20000);run('calculateShiftDifference()');assert.match(node('shift-handover-cash-display').textContent,/109[.,]000/);assert.match(node('shift-report-thermal-preview').innerHTML,/Test variance/);
  res('closeShift',{success:false,message:'fixture conflict'});run('confirmCloseShift()');await tick();assert.match(last(),/fixture conflict/);eq('isShiftOpened',true);
  res('closeShift',Error('offline'));run('confirmCloseShift()');await tick();assert.match(last(),/Chưa thể kết ca/);
  res('closeShift',{success:true,stats});run('confirmCloseShift()');await tick();eq('isShiftOpened',false);eq('isStaleShift',false);assert.equal(storage.size,0);assert.equal(requests.at(-1).body.retained_cash,20000);assert.match(last(),/kết ca thành công/);assert.equal(node('shiftModal').dataset.shiftMode,'open');
  assert.ok(f.timers.some(t=>t.ms===250));
  f.modal('customAlertModal').hide();
  res('getShiftStatus',Error('offline'));await run('checkOpenShiftFromDB()');eq('isShiftOpened',false);
}
async function floor(){
  const f=setup(),{run,eq,node,res,val,last,requests}=f;
  const badges=[1,2,3,4,5,6].map(i=>{const b=node('table-btn-'+i);b.className='table-badge status-available';b.querySelector('.fw-bold').innerText='Bàn '+i;b.setAttribute('data-area-id',i===6?2:1);return b});
  f.lists.set('#table-section .table-badge',badges);f.lists.set('.table-badge',badges);
  const record=(id,table,mins,pending=0)=>({table_id:table,reservation_id:id,reservation_time:dateAt(mins)+':00',customer_name:'<Fixture>',customer_phone:'0901234567',guests:3,note:'<note>',cancel_pending:pending});
  const data=[record(11,1,30),record(12,2,-30),record(13,3,200),record(14,4,30,1),record(15,5,30),record(16,6,30)];
  const tables=badges.map((_,i)=>({table_id:i+1,table_name:'Bàn '+(i+1)}));
  badges[4].className='status-occupied';badges[5].className='status-paid';
  const refresh=()=>res('getReservations',{success:true,tables,reservations:data});
  refresh();await run('fetchReservationsFromDB()');
  assert.ok(badges[0].classList.contains('status-reserved'));assert.match(badges[1].querySelector('.status-label').innerText,/Quá giờ/);assert.match(badges[2].querySelector('.status-label').innerText,/Hẹn/);assert.ok(badges[3].classList.contains('status-available'));assert.ok(badges[4].classList.contains('status-occupied'));assert.ok(badges[5].classList.contains('status-paid'));eq('getNextReservationForTable(4)',null);
  run('selectTable(1,"Bàn 1")');assert.equal(node('shiftModal').dataset.shiftMode,'open');assert.match(node('shiftModalTitle').innerHTML,/BẮT BUỘC MỞ CA/);f.modal('shiftModal').hide();
  run('isShiftOpened=true;selectTable(1,"Bàn 1")');assert.match(node('alertTitle').textContent,/giữ chỗ/);assert.match(node('alertMessage').innerHTML,/&lt;Fixture&gt;/);node('r4-res-secondary').onclick();
  run('selectTable(2,"Bàn 2")');assert.match(node('alertTitle').textContent,/quá giờ/);node('r4-res-secondary').onclick();assert.equal(String(node('cancel-target-res-id').value),'12');f.modal('cancelReserveModal').hide();
  run('selectTable(3,"Bàn 3")');assert.match(node('alertTitle').textContent,/sắp tới/);node('r4-res-secondary').onclick();eq('turnaroundTablesMap[3]',true);eq('currentTableId',3);assert.equal(requests.at(-1).body.status,'occupied');
  run('releasePaidTable(3)');eq('turnaroundTablesMap[3]',undefined);assert.match(badges[2].querySelector('.status-label').innerText,/Hẹn/);
  run('releasePaidTable(1)');assert.ok(badges[0].classList.contains('status-reserved'));
  run('releasePaidTable(4)');assert.ok(badges[3].classList.contains('status-available'));
  run('tableMergedTargetMap[2]=3;tableMergeSourcesMap[3]=[2];selectTable(2,"Bàn 2")');assert.match(node('alertTitle').innerText,/Gộp/);
  run('releaseMergedSourceTable(2)');await tick();eq('tableMergeSourcesMap[3].length',0);
  run('tableReservationData[6]=[];selectTable(6,"Bàn 6")');assert.match(node('alertTitle').innerText,/Thanh Toán/);
  run('proceedSelectPaidTable(6,"Bàn 6")');assert.equal(node('btn-release-table').classList.contains('d-none'),false);
  run('openReservationManagerModal()');await tick();assert.match(node('reserve-target-table').innerHTML,/Bàn 1/);
  assert.match(node('reservation-manager-tbody').innerHTML,/Chờ duyệt hủy/);run('checkReservationTableWarning({value:"1"})');assert.match(node('reservation-table-alert-box').innerHTML,/90 phút/);run('checkReservationTableWarning({value:"99"})');assert.ok(node('reservation-table-alert-box').classList.contains('d-none'));
  const save=node('save-res');f.singles.set('#tab-res-form button.btn-warning',save);
  val('reserve-target-table','');run('confirmReserveTable()');assert.match(last(),/chọn bàn/);
  val('reserve-target-table','1');val('reserve-guest-count',0);run('confirmReserveTable()');assert.match(last(),/Số lượng khách/);
  run('confirmReserveTable()');assert.match(last(),/đầy đủ/);
  val('reserve-customer-name','Test');val('reserve-customer-phone','123');run('confirmReserveTable()');assert.match(last(),/10 chữ số/);
  val('reserve-customer-phone','0901234567');
  const reserveAt=m=>{const [d,t]=dateAt(m).split(' ');val('reserve-date',d);val('reserve-time',t)};
  reserveAt(20);run('confirmReserveTable()');assert.match(last(),/tối thiểu 2/);reserveAt(1500);run('confirmReserveTable()');assert.match(last(),/tối đa/);
  val('reserve-target-table',3);reserveAt(200);run('confirmReserveTable()');assert.match(last(),/90 phút/);
  val('reserve-target-table',4);reserveAt(250);val('reserve-note','No straw');
  save.disabled=true;const n=requests.length;run('confirmReserveTable()');assert.equal(requests.length,n);save.disabled=false;
  res('createReservation',{success:false,message:'Server rejects slot'});run('confirmReserveTable()');await tick();assert.match(last(),/rejects slot/);assert.equal(save.disabled,false);
  res('createReservation',Error('offline'));run('confirmReserveTable()');await tick();assert.match(last(),/Chưa thể lưu/);
  res('createReservation',{success:true,reservation_id:99});data.push(record(99,4,250));refresh();run('confirmReserveTable()');await tick();eq('tableReservationData[4].some(x=>x.id===99)',true);assert.match(last(),/Đã ghi nhận/);
  run('openCancelModalForTable(4,"Bàn 4","")');run('confirmCancelReserve()');assert.match(last(),/chọn đúng/);val('cancel-target-res-id','99');val('cancel-reserve-reason-select','other');run('toggleCancelOtherReason({value:"other"});confirmCancelReserve()');assert.match(last(),/lý do/);
  val('cancel-reserve-other-reason','Customer changed plan');const btn=node('cancel-btn');f.singles.set('#cancelReserveModal .btn-danger',btn);
  res('cancelReservation',{success:false,message:'Not authorized'});run('confirmCancelReserve()');await tick();assert.match(last(),/Not authorized/);
  res('cancelReservation',Error('offline'));run('confirmCancelReserve()');await tick();assert.match(last(),/gián đoạn/);
  data.at(-1).cancel_pending=1;refresh();res('cancelReservation',{success:true,cancel_pending:true,message:'Pending'});run('confirmCancelReserve()');await tick();assert.equal(btn.disabled,false);assert.match(last(),/Pending/);assert.match(node('reservation-manager-tbody').innerHTML,/Chờ duyệt hủy/);
  await run('checkInReservation(4,"99")');assert.match(last(),/chờ duyệt/);
  res('checkInReservation',{success:false,message:'Already checked'});await run('checkInReservation(1,"11")');assert.match(last(),/Already checked/);
  res('checkInReservation',{success:true});data.shift();refresh();res('searchCustomer',{success:true,customer:{id:8,customer_name:'Test',phone:'0901234567',member_rank:'Gold',total_points:50}});await run('checkInReservation(1,"11")');await tick();eq('currentTableId',1);eq('selectedCustomer.id',8);assert.match(node('table-reservation-note').innerText,/Check-in/);assert.ok(badges[0].classList.contains('status-occupied'));
  res('getActiveTableStates',{success:true,tables:{1:{status:1,cart:[{id:1,name:'Drink',price:10000,qty:2}]},6:{status:3}}});await run('restoreActiveTablesFromDB()');eq('cart[0].qty',2);assert.ok(badges[5].classList.contains('status-paid'));
  run('openMergeTableModal()');assert.match(node('merge-source-table').innerHTML,/Bàn 1/);
  node('merge-source-table').options=[{getAttribute:()=>1}];node('merge-target-table').options=[{getAttribute:()=>1}];run('checkMergeSameArea()');assert.equal(node('same-area-keep-source-box').classList.contains('d-none'),false);node('merge-target-table').options=[{getAttribute:()=>2}];run('checkMergeSameArea()');assert.ok(node('same-area-keep-source-box').classList.contains('d-none'));
  val('split-source-table',1);run('openSplitTableModal()');assert.match(node('split-items-list').innerHTML,/Drink/);assert.doesNotMatch(node('split-target-table').innerHTML,/value="6"/);
  const boxes=[node('chk1'),node('chk2')];f.lists.set('.split-item-chk',boxes);run('toggleSelectAllSplitItems({checked:true})');assert.ok(boxes.every(x=>x.checked));
  val('split-source-table',99);run('loadSplitItems()');assert.match(node('split-items-list').innerHTML,/không có món/);
  run('activeOrders={};openSplitTableModal();openMergeTableModal()');assert.match(last(),/Không có bàn/);
}
async function crmAndChannels(){
  const f=setup(),{run,eq,node,res,val,last,requests}=f;
  run('switchOrderType("takeaway")');assert.equal(node('shiftModal').dataset.shiftMode,'open');assert.match(node('shiftModalTitle').innerHTML,/BẮT BUỘC MỞ CA/);f.modal('shiftModal').hide();
  run('isShiftOpened=true;switchOrderType("takeaway");addNewTakeawayCard()');eq('currentTableId','MV-02');
  run('cart=[{id:1,name:"Drink",price:20000,qty:2,printedQty:2,size:"L",sugar:"50%",toppings:["Pearls"],note:"No straw",selected_modifiers:[{group_code:"milk",label:"Oat",qty:2}]}];activeOrders[currentTableId]=cart;renderCart();renderTakeawayCards()');assert.match(node('cart-items').innerHTML,/Oat x2/);assert.match(node('cart-items').innerHTML,/disabled/);assert.match(node('takeaway-cards-grid').innerHTML,/2 sản phẩm/);
  run('selectedCustomer={id:1,total_points:1000,member_rank:"Gold",discount_percent:5};appliedPointsDiscount=1000;renderCart()');assert.equal(node('tier-discount-row').classList.contains('d-none'),false);assert.match(node('grand-total').innerText,/40[,.]090/);
  run('switchOrderType("online");addNewOnlineCard()');eq('currentTableId','GRAB-102');eq('selectedCustomer',null);run('switchOnlinePlatform("shopee");addNewOnlineCard()');eq('currentTableId','SHOPEE-102');assert.match(node('online-cards-grid').innerHTML,/SHOPEE-102/);assert.match(node('order-earned-points-val').innerText,/\+0 điểm/);
  run('switchOrderType("dine_in")');eq('currentTableId',null);assert.equal(node('btn-checkout').disabled,true);
  run('openCrmMemberModal()');assert.match(last(),/tra cứu/);
  val('cust-phone-input','12');run('searchCustomerByPhone()');assert.match(last(),/số điện thoại/);val('cust-phone-input','0901234567');
  res('searchCustomer',{success:false});run('searchCustomerByPhone()');await tick();assert.match(last(),/Không tìm thấy/);
  res('searchCustomer',Error('offline'));run('searchCustomerByPhone()');await tick();assert.match(last(),/Lỗi kết nối/);
  res('searchCustomer',{success:true,customer:{id:1,customer_name:'Test',total_points:1000,member_rank:'Gold'},loyalty_settings:{vnd_per_point_redeem:200}});run('searchCustomerByPhone()');await tick();eq('selectedCustomer.id',1);assert.match(node('cust-rank-badge').className,/warning/);
  res('getRewards',{success:true,rewards:[{id:1,reward_name:'Low',points_required:10,min_rank:'Bronze',stock:5},{id:2,reward_name:'Locked',points_required:5,min_rank:'VIP',stock:10},{id:3,reward_name:'Empty',points_required:5,min_rank:'Bronze',stock:0},{id:4,reward_name:'Expensive',points_required:99999,min_rank:'Bronze',stock:2}]});
  for(const [rank,cls,next] of [['Bronze','secondary','Silver'],['Silver','primary','Gold'],['Gold','warning','Diamond'],['Diamond','info','VIP'],['VIP','danger','cao nhất']]){
    run('selectedCustomer.member_rank='+JSON.stringify(rank)+';displayCustomerInfo(selectedCustomer);openCrmMemberModal()');await tick();
    assert.match(node('cust-rank-badge').className,new RegExp(cls));assert.match(node('crm-modal-progress-text').innerText,new RegExp(next));
  }
  await run('renderTierRewardsInModal("Bronze",100)');const html=node('crm-tier-rewards-container').innerHTML;for(const label of ['Đổi Quà','Cần hạng VIP','Hết quà','Thiếu điểm'])assert.match(html,new RegExp(label));
  res('getRewards',Error('offline'));await run('renderTierRewardsInModal("Bronze",100)');assert.equal(node('crm-tier-rewards-container').innerHTML,'');
  run('openRegisterCustomerModal()');val('reg-cust-phone','123');run('confirmRegisterCustomer()');assert.match(last(),/10 số/);
  val('reg-cust-phone','0901111111');val('reg-cust-name','New');val('reg-cust-email','test@example.invalid');
  f.responses.set('/customer/saveCustomer',{success:false,message:'Duplicate'});run('confirmRegisterCustomer()');await tick();assert.match(last(),/Duplicate/);
  f.responses.set('/customer/saveCustomer',Error('offline'));run('confirmRegisterCustomer()');await tick();assert.match(last(),/gián đoạn/);
  f.responses.set('/customer/saveCustomer',{success:true,customer:{id:2,customer_name:'New',member_rank:'Bronze'}});run('confirmRegisterCustomer()');await tick();eq('selectedCustomer.id',2);assert.equal(requests.at(-1).body.email,'test@example.invalid');assert.equal(node('reg-cust-name').value,'');
  run('cart=[{id:1,name:"Drink",price:10000,qty:1},{id:2,name:"Gift",price:0,qty:1,is_gift:true}];detachCustomer()');eq('cart.length',1);eq('selectedCustomer',null);
  run('adminUpdateVatSetting()');assert.equal(node('vatSettingModal').classList.contains('show'),true);
  val('vat-setting-input',101);await run('saveVatSettingFromModal()');assert.match(last(),/không hợp lệ/);
  val('vat-setting-input',7);res('updateVatSetting',{success:false});await run('saveVatSettingFromModal()');eq('currentVatPercent',8);
  res('updateVatSetting',Error('offline'));await run('saveVatSettingFromModal()');assert.match(last(),/Lỗi kết nối/);
  res('updateVatSetting',{success:true,message:'OK'});await run('saveVatSettingFromModal()');eq('currentVatPercent',7);assert.equal(requests.at(-1).body.vat_percent,7);
  const c=setup('cashier');c.run('adminUpdateVatSetting()');assert.match(c.last(),/Chỉ tài khoản Admin/);c.run('selectedCustomer={member_rank:"Bronze"};openCrmMemberModal()');await tick();assert.equal(c.node('manual-redeem-pts').disabled,true);
}
async function history(){
  const f=setup(),{run,eq,node,res,requests}=f;
  const date=new Date().toISOString(),orders=['dine_in','takeaway','grab','shopee'].map((type,i)=>({id:i+1,order_code:'HD-'+i,order_type:type,table_id:i===0?1:null,created_at:date,total_amount:i===0?30000:0,final_amount:32400,vat_percent:8,discount:i===0?1000:0,items:i===0?[{product_name:'Drink',quantity:2,price:15000,size:'L',sugar:'50%',toppings:['Pearls'],note:'Test'},{name:'Cake',qty:1,price:0,isCake:true}]:[]}));
  run('currentShiftInfo.shift_id=7;currentBranchInfo={branch_name:"Fixture",address:"Address",phone:"0901234567"}');res('getOrderHistory',{success:true,orders});run('openOrderHistoryModal()');await tick();
  assert.match(requests.at(-1).query,/shift_id=7/);for(const s of ['Tại chỗ','Mang về','GRAB','SHOPEE','HD-0'])assert.match(node('order-history-list').innerHTML,new RegExp(s));eq('completedOrdersHistory.length',4);
  run('openReprintBillModal(99)');eq('selectedOrderForReprint',undefined);
  run('openReprintBillModal(0)');assert.match(node('reprint-receipt-content').innerHTML,/Pearls/);assert.match(node('reprint-receipt-content').innerHTML,/Chiết khấu/);
  run('openReprintBillModal(2)');assert.match(node('reprint-receipt-content').innerHTML,/ĐƠN APP \(GRAB\)/);assert.match(node('reprint-receipt-content').innerHTML,/Chi tiết sản phẩm/);
  node('reprint-receipt-content').innerText='Mã Đơn: HD-2';run('printPOSReceipt("reprint-receipt-content")');assert.match(f.prints.at(-1),/^HoaDon_HD-2_/);assert.equal(f.context.document.title,'POS');assert.equal(f.context.document.body.classList.contains('pos-printing'),false);
  res('getOrderHistory',{success:true,orders:[]});run('openOrderHistoryModal()');await tick();assert.match(node('order-history-list').innerHTML,/Chưa có đơn/);
  res('getOrderHistory',Error('offline'));run('openOrderHistoryModal()');await tick();assert.match(node('order-history-list').innerHTML,/Không thể tải/);
}
async function paymentLifecycle(){
  const f=setup(),{run,eq,node,res,val,last,requests}=f;
  run('isShiftOpened=true;currentShiftInfo={shift_id:7,cashierId:"NV001",initialCash:0};openCheckoutModal()');assert.equal(node('checkoutModal').classList.contains('show'),false);
  const card=node('drink-card');card.setAttribute('data-stock',2);f.singles.set('.product-item[data-product-id="1"]',card);
  run('currentTableId=1;cart=[{id:1,name:"Drink",category_id:1,price:20000,qty:2,manage_stock:1,size:"L",toppings:["Pearls"]},{id:2,name:"Cake",category_id:5,price:10000,qty:1,isCake:true},{id:4,name:"Top",category_id:4,price:5000,qty:1}];activeOrders[1]=cart;selectedCustomer={id:1,member_rank:"Gold",discount_percent:5};appliedPointsDiscount=1000;pointsToRedeem=10;openCheckoutModal(true)');
  assert.match(node('checkoutModalTitle').innerHTML,/GIỮ BÀN/);assert.match(node('receipt-preview-content').innerHTML,/Ưu đãi hạng thẻ/);assert.match(node('receipt-preview-content').innerHTML,/Trừ điểm/);
  const paid=Number(node('cash-given').value);assert.equal(paid,55480);
  res('checkout',{success:true});run('sendOrderToMySQLBackend({payment_method:"cash"})');await tick();eq('shiftStats.totalCashSales',paid);eq('shiftStats.totalCakes',1);eq('shiftStats.totalCups',2);assert.equal(card.getAttribute('data-stock'),'0');assert.ok(card.querySelector('.product-card').classList.contains('product-unavailable'));assert.ok(node('table-btn-1').classList.contains('status-paid'));assert.equal(requests.find(x=>x.route==='/order/checkout').body.points_redeemed,10);assert.ok(f.timers.some(t=>t.ms===350));
  const [d,t]=dateAt(30).split(' ');run('tableReservationData[1]=[{id:10,date:'+JSON.stringify(d)+',time:'+JSON.stringify(t)+'}];tableReservationData[2]=tableReservationData[1];tableMergeSourcesMap[1]=[2,3];tableMergedTargetMap={2:1,3:1};turnaroundTablesMap[1]=true;currentTableId=1;cart=[{id:2,name:"Cake",category_id:5,price:10000,qty:1,isCake:true}];activeOrders[1]=cart;openCheckoutModal(false);finishPaymentSuccess(10800,"banking")');
  eq('shiftStats.totalBankSales',10800);eq('tableMergedTargetMap[2]',undefined);assert.ok(node('table-btn-1').classList.contains('status-reserved'));assert.ok(node('table-btn-2').classList.contains('status-reserved'));assert.ok(node('table-btn-3').classList.contains('status-available'));
  run('switchOrderType("takeaway");cart=[{id:1,name:"Drink",category_id:1,price:20000,qty:1}];activeOrders[currentTableId]=cart;openCheckoutModal(false);finishPaymentSuccess(21600,"cash")');eq('activeTakeawayCards[0]','MV-02');eq('currentTableId','MV-02');
  for(const [platform,cardCode] of [['grab','GRAB-102'],['shopee','SHOPEE-102']]){
    run('switchOrderType("online");switchOnlinePlatform('+JSON.stringify(platform)+');cart=[{id:1,name:"Drink",category_id:1,price:22000,qty:1}];activeOrders[currentTableId]=cart;openCheckoutModal();');assert.match(node('checkoutModalTitle').innerHTML,/ĐƠN APP/);assert.equal(node('app-commission-rate-select').value,'20');run('finishPaymentSuccess(23760,"app")');eq('currentTableId',cardCode);
  }
  eq('shiftStats.totalAppSales',47520);eq('shiftStats.totalOrders',5);
  run('toggleTableMapCollapse(true)');assert.ok(node('table-map-body-collapse').classList.contains('d-none'));run('toggleTableMapCollapse()');assert.equal(node('table-map-body-collapse').classList.contains('d-none'),false);
  res('checkout',{success:false,message:'stock conflict'});run('cart=[{id:1,name:"Drink",price:1000,qty:1}];sendOrderToMySQLBackend()');await tick();assert.match(last(),/stock conflict/);eq('cart.length',1);
  res('checkout',Error('offline'));run('sendOrderToMySQLBackend()');await tick();assert.match(last(),/Lỗi kết nối/);assert.equal(node('btn-confirm-checkout-action').disabled,false);
}
(async()=>{for(const fn of [shifts,floor,crmAndChannels,history,paymentLifecycle]){await fn();console.log('PASS POS workflow '+fn.name)}})().catch(e=>{console.error(e);process.exitCode=1});
