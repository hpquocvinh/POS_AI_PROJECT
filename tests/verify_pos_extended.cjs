// Unit tests for real POS functions. Only browser/transport/render boundaries are replaced.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const source=path.resolve(__dirname,'../web_pos/public/js/pos.js');
const file=fs.readFileSync(source,'utf8');
function fixture(role='admin'){
    const nodes=new Map(), selectors=new Map(), singles=new Map(), calls=[], alerts=[];
    function node(id){
        if(!nodes.has(id)){
            const classes=new Set();
            nodes.set(id,{id,value:'',innerText:'',innerHTML:'',textContent:'',style:{},dataset:{},attrs:{},
                classList:{add:(...xs)=>xs.forEach(x=>classes.add(x)),remove:(...xs)=>xs.forEach(x=>classes.delete(x)),contains:x=>classes.has(x),toggle:x=>classes.has(x)?(classes.delete(x),false):(classes.add(x),true)},
                querySelector(s){return node(id+' '+s);},focus(){this.focused=true;},getAttribute(k){return this.attrs[k]??null;},setAttribute(k,v){this.attrs[k]=String(v);}});
        }return nodes.get(id);
    }
    let response={success:true}, transportError=false;
    const context=vm.createContext({window:{POS_CONFIG:{baseUrl:'http://fixture.invalid',branchId:1,userRole:role,toppingCatId:4}},
        document:{addEventListener(){},getElementById:node,querySelectorAll:s=>selectors.get(s)||[],querySelector:s=>singles.get(s)||null},
        CSS:{escape:String},Set,URL,Promise,localStorage:{getItem(){return null;}},
        console:{log(){},warn(){},error(){}},setTimeout,clearTimeout,
        fetch:async(url,options={})=>{calls.push({url,data:options.body?JSON.parse(options.body):undefined});if(transportError)throw Error('fixture outage');return {json:async()=>response};},
        alerts, modal:{show(){},hide(){}}, renderCount:0, completed:[]});
    vm.runInContext(file,context,{filename:source});
    const run=code=>vm.runInContext(code,context);
    const eq=(code,v)=>assert.equal(run(code),v,code);
    // Observe downstream UI effects without replacing the functions under test.
    run("showCustomAlert=(...a)=>alerts.push(a);renderCart=()=>renderCount++;renderTakeawayCards=()=>{};renderOnlineCards=()=>{};customAlertModal=modal;optionModal=modal;stickerPrintModal=modal;crmMemberModal=modal;");
    return {run,eq,node,selectors,singles,calls,alerts,context,response:v=>response=v,fail:()=>transportError=true};
}
const a=fixture(),{run,eq,node,calls,alerts,selectors,singles}=a;
const flush=()=>new Promise(r=>setImmediate(r));
const asNumber=s=>Number(String(s).replace(/[^0-9-]/g,''));
(async()=>{
    // Quantity rules: printed items cannot be removed or reduced, stock/expiry warning
    // allows explicit acknowledgement, unprinted items may be removed.
    run('cart=[{id:1,name:"Test",qty:2,printedQty:2,manage_stock:1,stock_quantity:2,price:10000}];currentTableId=90');
    run('changeQty(0,-1);removeItem(0);clearCart()');
    eq('cart[0].qty',2);assert.equal(alerts.length,3);
    run('changeQty(0,1)');
    eq('cart[0].qty',2);assert.match(node('alertMessage').innerHTML,/vượt quá tồn kho/);
    node('btn-force-order-stock').onclick();eq('cart[0].qty',3);
    run('changeQty(0,1)');eq('cart[0].qty',4);
    run('cart[0].printedQty=0;changeQty(0,-1);removeItem(0)');eq('cart.length',0);
    run('cart=[{id:2,name:"Expired",qty:1,price:1,manage_stock:0,expiry_date:"2000-01-01"}];currentTableId=90;changeQty(0,1)');
    assert.match(node('alertMessage').innerHTML,/HẾT HẠN/);eq('cart[0].qty',1);
    run('clearCart()');eq('cart.length',0);eq('confirmedStockBypassIds.size',0);

    // Modifier required/maximum counts and clamped stepper quantity.
    run('groups=[{code:"size",name:"Size",type:"single",min_select:1,max_select:1}]');
    assert.throws(()=>run('collectDynamicModifiers(groups)'),/yêu cầu chọn/);
    selectors.set('.pos-modifier-option[data-group-code="size"]:checked',[{id:'m',dataset:{label:'Size M',price:'0'}},{id:'l',dataset:{label:'Size L',price:'6000'}}]);
    assert.throws(()=>run('collectDynamicModifiers(groups)'),/yêu cầu chọn/);
    selectors.set('.pos-modifier-option[data-group-code="size"]:checked',[{id:'l',dataset:{label:'Size L',price:'6000'}}]);
    selectors.set('.pos-modifier-option[data-group-code="topping"]:checked',[{id:'pearls',dataset:{label:'Pearls',price:'3000',maxQty:'3'}}]);
    singles.set('.pos-modifier-qty[data-for="pearls"]',{value:'9'});
    run('groups.push({code:"topping",name:"Topping",type:"stepper",min_select:0,max_select:2})');
    eq('collectDynamicModifiers(groups).extra',15000);eq('collectDynamicModifiers(groups).selected[1].qty',3);
    node('item-note').value='  No straw  ';
    run('selectedProductForModal={id:2,category_id:1,name:"Drink",price:30000,manage_stock:0};activeModalModifiers=groups;currentOrderType="online";currentTableId="GRAB-101";confirmAddToCart()');
    eq('cart[0].price',48000);eq('cart[0].size','L');eq('cart[0].note','No straw');eq('cart[0].toppings[0]','Pearls');
    eq('activeOrders["GRAB-101"].length',1);

    // Loyalty discounts: actual calculations, cap by available points and bill.
    run('cart=[{id:1,name:"Drink",price:30000,qty:1}];currentOrderType="dine_in";selectedCustomer={id:1,total_points:100,member_rank:"Gold",discount_percent:5};posLoyaltySettings.vnd_per_point_redeem=100;pointsToRedeem=0;appliedPointsDiscount=0');
    eq('getBillAmountBeforePointRedeem()',30780);
    run('autoRoundBillWithPoints()');assert.equal(Number(node('manual-redeem-pts').value),8);
    node('manual-redeem-pts').value='0';run('applyManualPointsRedeem()');eq('pointsToRedeem',0);
    node('manual-redeem-pts').value='101';run('applyManualPointsRedeem()');eq('pointsToRedeem',0);
    node('manual-redeem-pts').value='8';run('applyManualPointsRedeem()');eq('pointsToRedeem',8);eq('appliedPointsDiscount',800);
    run('redeemPhysicalGift("Drink Voucher",20)');eq('pointsToRedeem',28);eq('cart[1].is_gift',true);eq('cart[1].price',0);
    run('redeemPhysicalGift("Expensive",1000)');eq('cart.length',2);
    run('clearPointsRedeem()');eq('pointsToRedeem',20);eq('appliedPointsDiscount',0);
    run('selectedCustomer.total_points=1000;cart=[{id:1,price:100,qty:1}];redeemedGiftsList=[];');
    node('manual-redeem-pts').value='100';run('applyManualPointsRedeem()');eq('appliedPointsDiscount',103);eq('pointsToRedeem',2);
    const cashier=fixture('cashier');
    cashier.run('selectedCustomer={id:1,total_points:99};autoRoundBillWithPoints();applyManualPointsRedeem()');
    cashier.eq('pointsToRedeem',0);assert.equal(cashier.alerts.length,2);

    // Cash amount, online commission, actual payload on payment and server rejection.
    run('cart=[{id:1,name:"Item",price:30000,qty:1}];currentOrderType="dine_in";currentTableId=90;currentShiftInfo.shift_id=42;selectedCustomer=null;pointsToRedeem=0;appliedPointsDiscount=0;currentVatPercent=8;finishPaymentSuccess=(...args)=>completed.push(args)');
    singles.set('#pills-cash-tab.active',{});
    node('cash-given').value='1000';run('calculateChange();processCheckout()');assert.match(node('cash-change').innerText,/Còn thiếu/);assert.equal(calls.length,0);
    node('cash-given').value='50000';run('calculateChange()');assert.equal(asNumber(node('cash-change').innerText),17600);
    run('processCheckout()');await flush();assert.equal(calls.at(-1).data.final_amount,32400);assert.equal(calls.at(-1).data.shift_id,42);assert.equal(calls.at(-1).data.payment_method,'cash');assert.equal(a.context.completed.length,1);
    a.response({success:false,message:'fixture stock shortage'});run('processCheckout()');await flush();assert.match(alerts.at(-1)[0],/fixture stock shortage/);assert.equal(a.context.completed.length,1);
    a.response({success:true});singles.delete('#pills-cash-tab.active');run('processCheckout()');await flush();assert.equal(calls.at(-1).data.payment_method,'banking');
    run('currentOrderType="online";onlinePlatform="shopee";selectedCustomer={id:1,total_points:100,member_rank:"Gold",discount_percent:5};appliedPointsDiscount=800;pointsToRedeem=8;');
    node('app-commission-rate-select').value='25';run('calculateAppNetPrice()');assert.equal(asNumber(node('app-commission-fee-val').innerText),-8100);assert.equal(asNumber(node('app-net-revenue-val').innerText),24300);
    node('app-order-code-input').value='';const before=calls.length;run('processCheckout()');assert.equal(calls.length,before);assert.equal(node('app-order-code-input').focused,true);
    node('app-order-code-input').value='CI-APP';node('app-driver-name-input').value='';node('app-driver-phone-input').value='';run('processCheckout()');await flush();
    const app=calls.at(-1).data;assert.equal(app.order_type,'shopee');assert.equal(app.payment_method,'app');assert.equal(app.discount,0);assert.equal(app.points_redeemed,0);assert.equal(app.app_order_code,'CI-APP');assert.equal(app.commission_rate,25);
    a.fail();run('processCheckout()');await flush();assert.match(alerts.at(-1)[0],/Lỗi kết nối/);assert.equal(node('btn-confirm-checkout-action').disabled,false);

    // Kitchen sticker counts and locking, without a physical printer.
    const b=fixture();b.run('currentTableId=90;cart=[{id:1,name:"Coffee",qty:3,printedQty:1,price:1,size:"L",sugar:"50%",ice:"No ice",toppings:["Pearls"],note:"No straw"}];sendToKitchen()');
    assert.equal((b.node('sticker-list-content').innerHTML.match(/sticker-mockup/g)||[]).length,2);
    assert.match(b.node('sticker-list-content').innerHTML,/No straw/);b.run('executeStickerPrint()');b.eq('cart[0].printedQty',3);
    b.run('sendToKitchen()');assert.match(b.alerts.at(-1)[0],/Tất cả sản phẩm/);
    b.run('notifyKitchenReady()');assert.match(b.alerts.at(-1)[0],/Thẻ báo số/);
    assert.equal(b.calls.at(-1).data.items[0].printedQty,3);

    // Merge/split quantities and persistence payloads. Observe the real state changes;
    // reservation refresh is an unrelated transport boundary.
    const t=fixture();
    t.run('mergeTableModal=modal;splitTableModal=modal;fetchReservationsFromDB=()=>{};loadCartForCurrentTable=()=>{cart=activeOrders[currentTableId]||[]};currentShiftInfo.shift_id=42;activeOrders={90:[{id:1,name:"Coffee",qty:3,printedQty:0}],92:[{id:2,name:"Tea",qty:1,printedQty:0}]}');
    t.node('merge-source-table').value='90';t.node('merge-target-table').value='90';
    t.run('confirmMergeTable()');t.eq('activeOrders[90][0].qty',3);assert.match(t.alerts.at(-1)[0],/trùng nhau/);
    t.node('merge-target-table').value='92';t.node('chk-keep-source-state').checked=true;
    t.run('confirmMergeTable()');t.eq('activeOrders[92].length',2);t.eq('tableMergedTargetMap[90]','92');
    t.eq('currentTableId',92);assert.equal(t.calls.at(-1).data.items.length,2);
    t.run('activeOrders={90:[{id:1,name:"Coffee",qty:3,printedQty:0}],92:[]}');
    t.node('split-source-table').value='90';t.node('split-target-table').value='92';
    t.node('table-btn-92').classList.add('status-paid');
    t.run('confirmSplitTable()');assert.match(t.alerts.at(-1)[0],/Bàn đích/);t.eq('activeOrders[90][0].qty',3);
    t.node('table-btn-92').classList.remove('status-paid');
    t.run('confirmSplitTable()');assert.match(t.alerts.at(-1)[0],/ít nhất 1 món/);
    t.node('split-chk-0').checked=true;t.node('split-qty-0').value='2';
    t.selectors.set('.split-item-chk:checked',[t.node('split-chk-0')]);
    t.run('confirmSplitTable()');t.eq('activeOrders[90][0].qty',1);t.eq('activeOrders[92][0].qty',2);
    t.node('split-qty-0').value='1';t.run('confirmSplitTable()');t.eq('activeOrders[90]',undefined);t.eq('activeOrders[92].reduce((sum,x)=>sum+x.qty,0)',3);
    assert.equal(t.calls.at(-1).data.items.reduce((sum,x)=>sum+x.qty,0),3);
    t.run('activeOrders={90:[{id:1,name:"Coffee",qty:1}],92:[]}');
    t.node('chk-keep-source-state').checked=false;t.run('confirmMergeTable()');t.eq('activeOrders[92][0].qty',1);
    assert.equal(t.calls.at(-2).data.status,'available');

    // Product card search, group filtering, platform markup and color state.
    const records=[['1','Cà phê sữa','1','1'],['2','Combo bánh','2','0'],['3','Trà','1','0']].map(([id,name,cat,best])=>{const el=node('card-'+id);el.attrs={'data-product-id':id,'data-name':name,'data-category':cat,'data-bestseller':best};node('product-price-'+id).attrs['data-base-price']='30000';return el;});
    selectors.set('.product-item',records);selectors.set('.cat-btn',[node('cat')]);node('search-product').value='ca phe';run('searchProduct()');assert.deepEqual(records.map(x=>x.style.display),['','none','none']);
    for(const [filter,expected] of [['all',['','','']],['bestseller',['','none','none']],['combo',['none','','none']],['1',['','none','']]]){run('filterCategory('+JSON.stringify(filter)+',document.getElementById("cat"))');assert.deepEqual(records.map(x=>x.style.display),expected);}
    run('currentOrderType="online";onlinePlatform="grab";updateProductPricesDisplay()');assert.equal(asNumber(node('product-price-1').innerText),33000);assert.equal(node('product-price-1').style.color,'#00b14f');
    run('onlinePlatform="shopee";updateProductPricesDisplay()');assert.equal(node('product-price-1').style.color,'#ff5722');
    run('currentOrderType="dine_in";updateProductPricesDisplay()');assert.equal(asNumber(node('product-price-1').innerText),30000);
    console.log('PASS POS extended: quantity/expiry, modifiers, loyalty, payments, kitchen, search and price display');
})().catch(e=>{console.error(e);process.exitCode=1;});
