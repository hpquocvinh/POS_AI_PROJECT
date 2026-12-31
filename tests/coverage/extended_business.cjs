// Đợt kiểm thử tích hợp bổ sung; chạy chỉ với fixture CI, không dùng DB thật.
const assert = require('node:assert/strict');
const {expect} = require('playwright/test');

exports.run = async ({admin,cashier,manager,scenario,go,api,post,form,htmlForm,closeModal,waitModalReady,warehouseAction,BASE,PASS}) => {
    if (BASE !== 'http://127.0.0.1:8765' || process.env.POS_COVERAGE_DB !== 'pos_coverage_test') throw Error('Fixture only');
    const p=admin.page,c=cashier.page;
    const future=(days)=>new Date(Date.now()+days*86400000).toISOString().slice(0,10);
    const findCustomer=async phone=>(await api(admin,'/customer/getCustomers?q='+phone)).customers.find(x=>x.phone===phone);
    const ingredientExists=async(code,exclude='')=>(await api(admin,'/product/checkIngredientCode?code='+encodeURIComponent(code)+'&exclude_id='+exclude,{success:null})).exists;
    const lots=async id=>(await api(admin,'/product/getIngredientBatches?id='+id)).batches;
    const total=xs=>xs.reduce((sum,x)=>sum+Number(x.remaining_qty),0);
    let ingId,memberId,shiftId;
    const ing={ingredient_code:'CI-ING-06',ingredient_name:'CI Converted Ingredient',category_id:'2',unit:'gam',
        purchase_unit:'kg',conversion_rate:'1000',cost_price:'100000',stock_quantity:'2',min_stock:'100',nearest_expiry_date:future(45)};

    await scenario('EX01 Ingredient required fields, negative stock, conversion and duplicate code',async()=>{
        await form(admin,'/staff/switchBranch',{branch_id:'1',scope:'working'});
        await form(admin,'/staff/switchBranch',{branch_id:'1',scope:'report'});
        await htmlForm(admin,'/product/storeIngredient',{...ing,ingredient_name:''});
        assert.equal(await ingredientExists(ing.ingredient_code),false);
        await htmlForm(admin,'/product/storeIngredient',{...ing,stock_quantity:'-1'});
        assert.equal(await ingredientExists(ing.ingredient_code),false);
        await htmlForm(admin,'/product/storeIngredient',ing);
        assert.equal(await ingredientExists(ing.ingredient_code),true);
        await htmlForm(admin,'/product/storeIngredient',ing);
        await go(admin,'/product?tab=ingredients','#ingredientTable');
        const row=p.locator('#ingredientTable tbody tr').filter({hasText:ing.ingredient_name});
        await expect(row).toHaveCount(1);
        ingId=await row.locator('.btn-import-trigger').getAttribute('data-id');
        assert.ok(Number(ingId)>0);
        assert.equal(total(await lots(ingId)),2000);
        assert.equal(await ingredientExists(ing.ingredient_code,ingId),false);
        assert.equal((await api(admin,'/product/checkIngredientName?name='+encodeURIComponent(ing.ingredient_name),{success:null})).exists,true);
        assert.equal((await api(admin,'/product/checkIngredientName?name=&exclude_id='+ingId,{success:null})).exists,false);
    });
    await scenario('EX02 FEFO receipt with purchase-unit conversion, audit gain/loss and ledger',async()=>{
        assert.ok(ingId);
        await htmlForm(admin,'/product/importIngredient',{id:ingId,add_quantity:'0',import_unit_mode:'purchase'});
        assert.equal(total(await lots(ingId)),2000);
        await htmlForm(admin,'/product/importIngredient',{id:ingId,add_quantity:'1',import_unit_mode:'purchase',cost_price:'120000',expiry_date:future(30),import_note:'CI purchase conversion'});
        assert.equal(total(await lots(ingId)),3000);
        await htmlForm(admin,'/product/auditIngredient',{id:ingId,actual_quantity:'3100',audit_reason:'CI count gain'});
        assert.equal(total(await lots(ingId)),3100);
        await htmlForm(admin,'/product/auditIngredient',{id:ingId,actual_quantity:'3050',audit_reason:'CI count loss'});
        assert.equal(total(await lots(ingId)),3050);
        await htmlForm(admin,'/product/auditIngredient',{id:ingId,actual_quantity:'-1'});
        assert.equal(total(await lots(ingId)),3050);
        const logs=(await api(admin,'/product/getIngredientLogs?id='+ingId)).logs;
        assert.ok(logs.length>=3);
        await api(admin,'/product/getIngredientLogs?id=0',{success:false});
        await api(admin,'/product/getIngredientBatches?id=0',{success:false});
    });
    await scenario('EX03 Ingredient editing, code uniqueness and remove unused record',async()=>{
        assert.ok(ingId);
        await htmlForm(admin,'/product/updateIngredient',{...ing,id:ingId,ingredient_code:'I01'});
        assert.equal(await ingredientExists(ing.ingredient_code),true);
        await htmlForm(admin,'/product/updateIngredient',{...ing,id:ingId,ingredient_name:'CI Converted Updated',min_stock:'200'});
        await go(admin,'/product?tab=ingredients','#ingredientTable');
        await expect(p.locator('#ingredientTable tbody tr').filter({hasText:'CI Converted Updated'})).toHaveCount(1);
        const unused={...ing,ingredient_name:'CI Unused Ingredient',ingredient_code:'CI-UNUSED-06',purchase_unit:'gam',stock_quantity:'0'};
        await htmlForm(admin,'/product/storeIngredient',unused);
        await go(admin,'/product?tab=ingredients','#ingredientTable');
        const row=p.locator('#ingredientTable tbody tr').filter({hasText:unused.ingredient_name});
        const id=await row.locator('.btn-import-trigger').getAttribute('data-id');
        await htmlForm(admin,'/product/deleteIngredient',{id});
        assert.equal(await ingredientExists(unused.ingredient_code),false);
        await htmlForm(admin,'/product/deleteIngredient',{id:'1'});
        assert.equal(await ingredientExists('I01'),true,'Ingredient used in BOM must be retained');
    });
    await scenario('EX04 Dispose expired batch, branch isolation and duplicate disposition',async()=>{
        const expired=(await lots(1)).find(x=>Number(x.id)===3);
        assert.ok(expired && Number(expired.remaining_qty)>0);
        await form(manager,'/product/disposeBatch',{batch_id:'3',reason:'CI cross branch'},200,false);
        await form(cashier,'/product/disposeBatch',{batch_id:'3',reason:'CI cashier denied'},403,false);
        await form(admin,'/product/disposeBatch',{batch_id:'0',reason:'CI invalid'},200,false);
        await form(admin,'/product/disposeBatch',{batch_id:'3',reason:'CI expired'});
        const after=(await lots(1)).find(x=>Number(x.id)===3);
        assert.ok(!after || Number(after.remaining_qty)===0);
        await form(admin,'/product/disposeBatch',{batch_id:'3',reason:'CI duplicate'},200,false);
    });
    await scenario('EX05 Member registration on POS, profile edit, validation and rank',async()=>{
        const person={name:'CI Additional Member',phone:'0100000060'};
        await post(cashier,'/order/registerCustomer',{...person,name:''},200,false);
        await post(cashier,'/order/registerCustomer',{...person,phone:'123'},422,false);
        const created=await post(cashier,'/order/registerCustomer',person);
        memberId=Number(created.customer.id); assert.ok(memberId);
        await post(cashier,'/order/registerCustomer',person,200,false);
        const updated={id:memberId,customer_name:'CI Updated Member',phone:'0100000061',email:'ci-member@example.invalid',address:'CI street',birthday:'2000-01-15',member_rank:'Silver'};
        await post(admin,'/customer/saveCustomer',{...updated,phone:'0100000000'},200,false);
        await post(admin,'/customer/saveCustomer',{...updated,email:'invalid'},200,false);
        await post(admin,'/customer/saveCustomer',{...updated,member_rank:'INVALID'},422,false);
        await post(admin,'/customer/saveCustomer',updated);
        const actual=await findCustomer(updated.phone);
        assert.ok(actual);
        assert.equal(actual.customer_name,updated.customer_name);
        assert.equal(actual.member_rank,'Silver');
        await post(cashier,'/customer/saveCustomer',{...updated,member_rank:'VIP'});
        assert.equal((await findCustomer(updated.phone)).member_rank,'Silver','Cashier cannot change membership rank');
        await api(admin,'/customer/getCustomerDetail?id=0',{success:false});
        await api(admin,'/customer/getCustomerDetail?id=99999999',{success:false});
    });
    await scenario('EX06 CRM balance adjustment, gift redemption and transaction history',async()=>{
        assert.ok(memberId);
        const reward=(await api(cashier,'/order/getRewards')).rewards.find(x=>x.reward_name==='CI Reward');
        assert.ok(reward);
        const gift={customer_id:memberId,reward_id:Number(reward.id)};
        await post(cashier,'/order/redeemGift',gift,403,false);
        await post(admin,'/order/redeemGift',gift,200,false);
        await post(admin,'/order/redeemGift',{...gift,reward_id:0},200,false);
        await post(admin,'/order/redeemGift',{...gift,reward_id:99999999},200,false);
        await post(admin,'/customer/adjustPoints',{customer_id:memberId,points_delta:0},200,false);
        await post(admin,'/customer/adjustPoints',{customer_id:99999999,points_delta:1},200,false);
        assert.equal((await post(admin,'/customer/adjustPoints',{customer_id:memberId,points_delta:45,reason:'CI earned points'})).new_points,45);
        assert.equal((await post(admin,'/order/redeemGift',gift)).new_points,25);
        assert.equal((await post(admin,'/order/redeemGift',gift)).new_points,5);
        await post(admin,'/order/redeemGift',gift,200,false);
        assert.equal(Number((await findCustomer('0100000061')).total_points),5);
        const detail=await api(admin,'/customer/getCustomerDetail?id='+memberId);
        assert.ok(JSON.stringify(detail).includes('CI Reward'));
        assert.ok(JSON.stringify(detail).includes('CI earned points'));
    });
    await scenario('EX06B Browser CRM profile edit, points history and sort filters',async()=>{
        assert.ok(memberId);
        await go(admin,'/customer','#crm-customers-tbody');
        await p.locator('#crm-search-input').fill('0100000061');
        const row=p.locator('#crm-customers-tbody tr').filter({hasText:'CI Updated Member'});
        await expect(row).toHaveCount(1);
        await row.locator('button[title="Chỉnh sửa"]').click();
        await expect(p.locator('#cust-form-name')).toHaveValue('CI Updated Member');
        await p.locator('#cust-form-email').fill('invalid');
        await p.locator('[onclick="saveCustomerForm()"]').click();
        await expect(p.locator('#customerFormModal')).toBeVisible();
        await p.locator('#cust-form-email').fill('ci-member@example.invalid');
        await p.locator('#cust-form-address').fill('CI Updated address');
        await p.locator('[onclick="saveCustomerForm()"]').click();
        await expect(p.locator('#customerFormModal')).toBeHidden();
        await expect(row).toContainText('CI Updated address');
        await row.locator('button[onclick^="openCustomerDetail("]').click();
        await expect(p.locator('#detail-cust-name')).toHaveText('CI Updated Member');
        await expect(p.locator('#detail-cust-points')).toContainText('5');
        await p.locator('#adjust-points-input').fill('10');
        await p.locator('#adjust-reason-input').fill('CI UI points');
        await p.locator('[onclick="submitAdjustPoints()"]').click();
        await expect(p.locator('#detail-cust-points')).toContainText('15');
        await closeModal(admin,'#customerDetailModal');
        for(const sort of ['points_desc','recent_desc','orders_desc','newest']){
            const response=await api(admin,'/customer/getCustomers?sort='+sort+'&rank=Silver&q=0100000061');
            assert.equal(response.customers.length,1);
            assert.equal(Number(response.customers[0].id),memberId);
        }
    });
    await scenario('EX06C Browser reward creation and edit with actual backend',async()=>{
        await go(admin,'/customer','#crm-customers-tbody');
        await p.locator('#tab-rewards-btn').click();
        await expect(p.locator('#crm-rewards-grid')).toContainText('CI Reward');
        await p.locator('[onclick="openRewardModal()"]').click();
        await p.locator('#reward-form-name').fill('CI Reward UI 06');
        await p.locator('#reward-form-pts').fill('0');
        await p.locator('[onclick="saveRewardForm()"]').click();
        await expect(p.locator('#rewardFormModal')).toBeVisible();
        await p.locator('#reward-form-pts').fill('30');
        await p.locator('#reward-form-rank').selectOption('Silver');
        await p.locator('#reward-form-stock').fill('4');
        await p.locator('#reward-form-desc').fill('CI reward description');
        await p.locator('[onclick="saveRewardForm()"]').click();
        await expect(p.locator('#rewardFormModal')).toBeHidden();
        const card=p.locator('.reward-catalog-card').filter({hasText:'CI Reward UI 06'});
        await expect(card).toBeVisible();
        const reward=(await api(admin,'/customer/getRewards')).rewards.find(x=>x.reward_name==='CI Reward UI 06');
        assert.ok(reward);
        await card.locator('[onclick^="openRewardModal("]').click();
        await expect(p.locator('#reward-form-pts')).toHaveValue('30');
        await p.locator('#reward-form-pts').fill('35');
        await p.locator('[onclick="saveRewardForm()"]').click();
        await expect(p.locator('#rewardFormModal')).toBeHidden();
        assert.equal(Number((await api(admin,'/customer/getRewards')).rewards.find(x=>Number(x.id)===Number(reward.id)).points_required),35);
        await post(admin,'/customer/deleteReward',{id:Number(reward.id)});
    });
    await scenario('EX07 Loyalty policy update and validation; SMTP disabled in CI',async()=>{
        const old=(await api(admin,'/customer/getLoyaltySettings')).settings;
        assert.ok(old);
        await post(manager,'/customer/saveLoyaltySettings',old,403,false);
        try{
            await post(admin,'/customer/saveLoyaltySettings',{...old,vnd_per_point_earn:0,vnd_per_point_redeem:0,bronze_multiplier:0});
            const updated=(await api(admin,'/customer/getLoyaltySettings')).settings;
            assert.equal(Number(updated.vnd_per_point_earn),1000);
            assert.equal(Number(updated.vnd_per_point_redeem),10);
            assert.equal(Number(updated.bronze_multiplier),1);
        }finally{await post(admin,'/customer/saveLoyaltySettings',old);}
        await post(admin,'/customer/sendBirthdayEmail',{customer_id:0},200,false);
        await post(admin,'/customer/sendBirthdayEmail',{customer_id:1},503,false);
    });
    await scenario('EX08 Export customer and order workbooks; access restrictions',async()=>{
        for(const route of ['/customer/exportExcel','/orderManage/exportExcel?date_preset=ALL']){
            const response=await admin.context.request.get(BASE+route);
            assert.equal(response.status(),200,route);
            const body=await response.body();
            assert.equal(body.readUInt32LE(0),0x04034b50,route+' OOXML zip');
            assert.ok(body.length>1000);
        }
        assert.equal((await manager.context.request.get(BASE+'/customer/exportExcel')).status(),403);
    });
    await scenario('EX09 Real opening shift with ephemeral password, duplicate opening and scope',async()=>{
        const hour=Number(new Intl.DateTimeFormat('en-GB',{timeZone:'Asia/Ho_Chi_Minh',hour:'2-digit',hourCycle:'h23'}).format(new Date()));
        const type=hour>=6&&hour<14?'morning':hour>=14&&hour<22?'afternoon':'night';
        const data={shift_type:type,initial_cash:100000,password:PASS};
        await post(cashier,'/order/openShift',{...data,password:''},200,false);
        const opened=await post(cashier,'/order/openShift',data);
        shiftId=Number(opened.shift_id);assert.ok(shiftId>0);
        const duplicate=await post(cashier,'/order/openShift',data,200,false);
        assert.equal(duplicate.requires_close,true);
        const status=await api(cashier,'/order/getShiftStatus');
        assert.equal(Number(status.shift.id),shiftId);
        assert.equal(status.has_open_shift,true);
        await post(cashier,'/order/updateTableStatus',{table_id:0,status:'available'},200,false);
        await post(cashier,'/order/updateTableStatus',{table_id:91,status:'occupied'},200,false);
    });
    const state=async id=>(await api(cashier,'/order/getActiveTableStates')).tables[String(id)];
    const setTable=async (id,status,items=[])=>post(cashier,'/order/syncTableOrderState',{table_id:id,status,items,shift_id:shiftId,vat_percent:8});
    const clear=async id=>setTable(id,'available',[]);
    const item={id:1,name:'Test direct',qty:2,price:30000,manage_stock:1,category_id:1};
    await scenario('EX10 Live table cart persistence, serving order, update and isolation',async()=>{
        assert.ok(shiftId);
        const data={table_id:90,status:'occupied',items:[item],shift_id:shiftId,vat_percent:8};
        await post(cashier,'/order/syncTableOrderState',{...data,shift_id:99999999},409,false);
        await post(cashier,'/order/syncTableOrderState',{...data,table_id:91},200,false);
        try{
            await setTable(90,'occupied',[item]);
            assert.equal(Number((await state(90)).status),1);
            assert.equal((await state(90)).cart[0].qty,2);
            await setTable(90,'occupied',[{...item,qty:3,note:'CI persistent note'}]);
            const cart=(await state(90)).cart;
            assert.equal(cart[0].qty,3);
            assert.equal(cart[0].note,'CI persistent note');
            await go(cashier,'/pos','#table-btn-90');
            await expect.poll(()=>c.evaluate(()=>isShiftOpened)).toBe(true);
            await expect.poll(()=>c.evaluate(()=>activeOrders['90']?.[0]?.qty)).toBe(3);
            await c.locator('#table-btn-90').click();
            await expect(c.locator('#grand-total')).toHaveText(/97[., ]200/);
        }finally{await clear(90);}
        assert.equal(Number((await state(90)).status),0);
        assert.deepEqual((await state(90)).cart,[]);
    });
    await scenario('EX11 Real browser cash checkout, rejected underpayment and successful receipt',async()=>{
        assert.ok(shiftId);
        await form(admin,'/product/updateBranchProductStock',{product_id:'1',stock_quantity:'30'});
        await c.addInitScript(()=>{window.print=()=>window.dispatchEvent(new Event('afterprint'));});
        await clear(90);
        await go(cashier,'/pos','#table-btn-90');
        await expect.poll(()=>c.evaluate(()=>isShiftOpened)).toBe(true);
        await c.locator('#table-btn-90').click();
        await c.locator('[data-product-id="1"]').first().click();
        await expect.poll(()=>c.evaluate(()=>cart.length)).toBe(1);
        await c.locator('#btn-pay-direct').click();
        await expect(c.locator('#checkoutModal')).toBeVisible();
        await c.locator('#cash-given').fill('1000');
        await c.locator('#btn-confirm-checkout-action').click();
        await expect(c.locator('#inline-payment-error')).toBeVisible();
        await c.locator('#cash-given').fill('50000');
        await expect(c.locator('#cash-change')).toContainText(/17[., ]600/);
        const responsePromise=c.waitForResponse(r=>new URL(r.url()).pathname==='/order/checkout'&&r.request().method()==='POST');
        await c.locator('#btn-confirm-checkout-action').click();
        const response=await responsePromise;
        assert.equal(response.status(),200);
        const result=await response.json();assert.equal(result.success,true,JSON.stringify(result));
        assert.ok(Number(result.order_id)>0);
        const detail=await api(admin,'/orderManage/getOrderDetail?id='+result.order_id);
        assert.equal(Number(detail.order.final_amount),32400);
        await expect(c.locator('#checkoutModal')).toBeHidden();
        await expect(c.locator('#table-btn-90')).toHaveClass(/status-paid/);
        await expect.poll(()=>c.evaluate(()=>cart.length)).toBe(0);
        await expect.poll(async()=>Number((await state(90)).status)).toBe(3);
        // Use fresh page for independent subsequent cases.
        await clear(90);
    });
    let idReject,idApprove;
    const pay=async code=>Number((await post(cashier,'/order/checkout',{shift_id:shiftId,order_code:code,order_type:'takeaway',
        items:[{...item,qty:1}],total_amount:30000,vat_percent:8,discount:0,final_amount:32400,customer_pay:35000,change_amount:2600,payment_method:'cash'})).order_id);
    await scenario('EX12 Cancellation request reject, duplicate and manager branch isolation',async()=>{
        assert.ok(shiftId);
        idReject=await pay('CI-EX06-REJECT');assert.ok(idReject);
        await post(admin,'/orderManage/requestCancel',{order_id:idReject,reason:'invalid role'},403,false);
        await post(cashier,'/orderManage/requestCancel',{order_id:idReject,reason:''},422,false);
        await post(cashier,'/orderManage/requestCancel',{order_id:idReject,reason:'CI reject request'});
        await post(cashier,'/orderManage/requestCancel',{order_id:idReject,reason:'CI duplicate'},409,false);
        const req=(await api(admin,'/orderManage/getCancelRequests')).requests.find(x=>Number(x.order_id)===idReject);
        assert.equal(req.status,'pending');
        await post(manager,'/orderManage/reviewCancelRequest',{request_id:Number(req.id),decision:'rejected'},404,false);
        await post(admin,'/orderManage/reviewCancelRequest',{request_id:Number(req.id),decision:'invalid'},422,false);
        await post(admin,'/orderManage/reviewCancelRequest',{request_id:Number(req.id),decision:'rejected',review_reason:'CI reject'});
        await post(admin,'/orderManage/reviewCancelRequest',{request_id:Number(req.id),decision:'rejected'},404,false);
        assert.equal((await api(admin,'/orderManage/getOrderDetail?id='+idReject)).order.order_status,'completed');
    });
    await scenario('EX13 Approve cancellation waste mode, correct stock disposition and review status',async()=>{
        assert.ok(shiftId);
        idApprove=await pay('CI-EX06-WASTE');assert.ok(idApprove);
        // The order model's stock transaction is also checked against SQL in database.php.
        await post(cashier,'/orderManage/requestCancel',{order_id:idApprove,reason:'CI prepared item'});
        const req=(await api(admin,'/orderManage/getCancelRequests')).requests.find(x=>Number(x.order_id)===idApprove);
        assert.ok(req);
        await post(admin,'/orderManage/reviewCancelRequest',{request_id:Number(req.id),decision:'approved',stock_action:'waste',review_reason:'CI not reusable'});
        const order=(await api(admin,'/orderManage/getOrderDetail?id='+idApprove)).order;
        assert.ok(['cancelled','refunded'].includes(order.order_status));
        await post(admin,'/orderManage/reviewCancelRequest',{request_id:Number(req.id),decision:'approved',stock_action:'waste'},404,false);
    });
    await scenario('EX14 Shift ending after new live transactions',async()=>{
        assert.ok(shiftId);
        await clear(90);
        await go(cashier,'/pos','#table-btn-90');
        await expect.poll(()=>c.evaluate(()=>isShiftOpened)).toBe(true);
        const expected=await c.evaluate(()=>currentShiftInfo.initialCash+shiftStats.totalCashSales);
        assert.ok(Number.isFinite(expected)&&expected>=100000);
        await post(cashier,'/order/closeShift',{shift_id:shiftId,ending_cash_actual:expected,retained_cash:100000,variance_note:'CI reconciliation'});
        assert.equal((await api(cashier,'/order/getShiftStatus')).has_open_shift,false);
    });
};
