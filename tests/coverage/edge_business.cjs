// API integration on the disposable CI database only.
const assert=require('node:assert/strict');
exports.run=async({admin,cashier,manager,scenario,api,post,form,BASE,PASS})=>{
 if(BASE!=='http://127.0.0.1:8765'||process.env.POS_COVERAGE_DB!=='pos_coverage_test')throw Error('Fixture only');
 const state=async id=>(await api(cashier,'/order/getActiveTableStates')).tables[id];
 const local=mins=>new Intl.DateTimeFormat('sv-SE',{timeZone:'Asia/Ho_Chi_Minh',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23'}).format(new Date(Date.now()+mins*60000));
 const payload={table_id:92,customer_name:'CI Edge booking',customer_phone:'0909123292',guest_count:3,reservation_time:local(180)};
 await scenario('EDGE01 Reservation validation, rejection and check-in transaction',async()=>{
   await post(cashier,'/order/createReservation',{...payload,table_id:0},200,false);
   await post(cashier,'/order/createReservation',{...payload,customer_phone:'123'},422,false);
   await post(cashier,'/order/createReservation',{...payload,reservation_time:local(30)},422,false);
   await post(cashier,'/order/createReservation',{...payload,reservation_time:local(1500)},422,false);
   await post(cashier,'/order/createReservation',{...payload,table_id:91},200,false);
   const id=Number((await post(cashier,'/order/reserveTable',payload)).reservation_id);assert.ok(id);
   await post(cashier,'/order/createReservation',{...payload,customer_phone:'0909123293'},200,false);
   await post(cashier,'/order/checkInReservation',{reservation_id:0},422,false);
   await post(manager,'/order/checkInReservation',{reservation_id:id},404,false);
   await post(cashier,'/order/cancelReservation',{reservation_id:id,reason:''},422,false);
   await post(cashier,'/order/cancelReservation',{reservation_id:id,reason:'CI cancellation request'});
   await post(cashier,'/order/cancelReservation',{reservation_id:id,reason:'CI duplicate'},409,false);
   await post(cashier,'/order/checkInReservation',{reservation_id:id},409,false);
   const req=(await api(admin,'/orderManage/getReservationCancelRequests')).requests.find(r=>Number(r.reservation_id)===id);assert.equal(req.status,'pending');
   await post(admin,'/orderManage/reviewReservationCancelRequest',{request_id:Number(req.id),decision:'rejected'},422,false);
   await post(admin,'/orderManage/reviewReservationCancelRequest',{request_id:Number(req.id),decision:'rejected',review_reason:'CI keep booking'});
   assert.equal((await api(admin,'/orderManage/getReservations')).reservations.find(r=>Number(r.id)===id).status,'confirmed');
   await post(cashier,'/order/checkInReservation',{reservation_id:id});
   assert.equal(Number((await state(92)).status),1);
   assert.equal((await api(admin,'/orderManage/getReservations')).reservations.find(r=>Number(r.id)===id).status,'completed');
   await post(cashier,'/order/checkInReservation',{reservation_id:id},409,false);
   await post(cashier,'/order/updateTableStatus',{table_id:92,status:'available'});
   const id2=Number((await post(cashier,'/order/createReservation',{...payload,customer_phone:'0909123294'})).reservation_id);
   await post(cashier,'/order/cancelReservation',{reservation_id:id2,reason:'CI request'});
   await post(admin,'/orderManage/cancelReservationDirect',{reservation_id:id2,reason:'CI manager cancellation'});
   assert.equal((await api(admin,'/orderManage/getReservations')).reservations.find(r=>Number(r.id)===id2).status,'cancelled');
   assert.equal((await api(admin,'/orderManage/getReservationCancelRequests')).requests.find(r=>Number(r.reservation_id)===id2).status,'approved');
 });
 await scenario('EDGE02 VAT authorization and persistence',async()=>{
   const before=Number((await api(cashier,'/order/getShiftStatus')).vat_percent);
   assert.ok(Number.isFinite(before));
   // The endpoint may reject the cashier at router level, or in the controller.
   const denied=await cashier.context.request.post(BASE+'/order/updateVatSetting',{data:{vat_percent:7},headers:{'X-CSRF-Token':cashier.csrf,Accept:'application/json'}});
   assert.ok([200,403].includes(denied.status()));assert.equal((await denied.json()).success,false);
   await post(admin,'/order/updateVatSetting',{vat_percent:-1},200,false);
   try{await post(admin,'/order/updateVatSetting',{vat_percent:7});assert.equal(Number((await api(cashier,'/order/getShiftStatus')).vat_percent),7);}
   finally{await post(admin,'/order/updateVatSetting',{vat_percent:before});}
 });
 await scenario('EDGE03 Checkout validation, QR and delivery commissions',async()=>{
   const hour=Number(new Intl.DateTimeFormat('en-GB',{timeZone:'Asia/Ho_Chi_Minh',hour:'2-digit',hourCycle:'h23'}).format(new Date()));
   const shift_type=hour>=6&&hour<14?'morning':hour>=14&&hour<22?'afternoon':'night';
   const shift=Number((await post(cashier,'/order/openShift',{shift_type,initial_cash:100000,password:PASS})).shift_id);assert.ok(shift);
   try{
     const base={shift_id:shift,order_code:'CI-EDGE-QR',order_type:'takeaway',items:[{id:1,name:'Test direct',qty:1,price:30000}],total_amount:30000,vat_percent:8,discount:0,final_amount:32400,customer_pay:32400,change_amount:0,payment_method:'banking'};
     await post(cashier,'/order/checkout',{...base,items:[]},200,false);
     await post(cashier,'/order/checkout',{...base,shift_id:0},200,false);
     await post(cashier,'/order/checkout',{...base,final_amount:-1},422,false);
     await post(cashier,'/order/checkout',{...base,vat_percent:9},200,false);
     await post(cashier,'/order/checkout',{...base,order_type:'invalid'},200,false);
     await post(cashier,'/order/checkout',{...base,commission_rate:15},200,false);
     await post(cashier,'/order/checkout',{...base,items:[{...base.items[0],qty:0}]},200,false);
     await post(cashier,'/order/checkout',{...base,items:[{...base.items[0],id:99999999}]},200,false);
     await post(cashier,'/order/checkout',{...base,order_type:'dine_in',table_id:91},200,false);
     await post(cashier,'/order/checkout',{...base,reservation_id:99999999},409,false);
     const receipt=Number((await post(cashier,'/order/checkout',base)).order_id);
     const d=(await api(admin,'/orderManage/getOrderDetail?id='+receipt)).order;
     assert.equal(d.payment_method,'banking');assert.equal(Number(d.final_amount),32400);
     await post(cashier,'/order/checkout',base,200,false);
     for(const [type,commission] of [['grab',20],['shopee',25]]){
       const app={...base,order_code:'CI-EDGE-'+type,app_order_code:'EDGE-'+type,driver_name:'CI Driver',driver_phone:'0909123412',order_type:type,payment_method:'app',commission_rate:commission,items:[{...base.items[0],price:33000}],total_amount:33000,final_amount:35640,customer_pay:35640};
       await post(cashier,'/order/checkout',{...app,commission_rate:99},200,false);
       const id=Number((await post(cashier,'/order/checkout',app)).order_id);
       const order=(await api(admin,'/orderManage/getOrderDetail?id='+id)).order;
       assert.equal(order.order_type,type);assert.equal(Number(order.commission_rate),commission);assert.equal(Number(order.net_amount),35640*(1-commission/100));
     }
     // Recipe fixture has exactly 18 g of ingredient 1 per size-M portion.
     const amount=async()=> (await api(admin,'/product/getIngredientBatches?id=1')).batches.reduce((sum,b)=>sum+Number(b.remaining_qty||0),0);
     const before=await amount();
     const bom={...base,order_code:'CI-EDGE-BOM',items:[{id:2,name:'Test drink',qty:1,price:36000,size:'L'}],total_amount:36000,final_amount:38880,customer_pay:38880};
     const bomId=Number((await post(cashier,'/order/checkout',bom)).order_id);assert.ok(bomId);
     assert.ok(Math.abs((before-await amount())-23.4)<0.01,'size L deducts 18 x 1.3');
     await post(admin,'/orderManage/cancelOrder',{order_id:bomId,reason:'CI restore unprepared',stock_action:'restore'});
     assert.ok(Math.abs((await amount())-before)<0.01,'exact ingredient lots restored');
     const stats=(await api(cashier,'/order/getShiftStatus')).stats;assert.ok(Number(stats.total_bank_sales)>=32400);assert.ok(Number(stats.total_app_sales)>0);
   }finally{
     const now=await api(cashier,'/order/getShiftStatus');
     if(now.has_open_shift)await post(cashier,'/order/closeShift',{shift_id:shift,ending_cash_actual:100000+Number(now.stats.total_cash_sales||0),retained_cash:100000,variance_note:'CI Edge reconciliation'});
   }
 });
 await scenario('EDGE04 Best seller and search boundaries',async()=>{
   await post(admin,'/product/syncBestSeller',{});
   const timeout=await api(cashier,'/order/checkShiftTimeout',{success:null});assert.equal(timeout.timeout,false);
   for(const shift_type of ['morning','afternoon','night'])assert.equal(typeof (await api(cashier,'/order/checkShiftTimeout?shift_type='+shift_type,{success:null})).timeout,'boolean');
   await api(cashier,'/order/searchCustomer?phone=',{success:false});
 });
};
