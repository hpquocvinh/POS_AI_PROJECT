// Browser + HTTP integration. Chạy trên POS fixture MariaDB tách biệt, không gọi dịch vụ ngoài.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {pathToFileURL} = require('node:url');
const {chromium} = require('playwright');
const ROOT = path.resolve(__dirname, '../..');
const BASE = process.env.POS_BASE_URL;
const PASS = process.env.POS_TEST_PASSWORD;
if (BASE !== 'http://127.0.0.1:8765' || process.env.POS_COVERAGE_DB !== 'pos_coverage_test' || !PASS)
  throw Error('Only disposable CI instance allowed');
const {expect} = require('playwright/test');
const results = [], cover = [];
async function scenario(name, test) {
    try { await test(); results.push({name, status:'PASS'}); console.log('PASS',name); }
    catch(e) { results.push({name,status:'FAIL',message:String(e)}); console.error('FAIL',name,e.message); }
}
async function session(browser) {
    const context = await browser.newContext({viewport:{width:1440,height:1000}, timezoneId:'Asia/Ho_Chi_Minh'});
    // Dùng đúng version thư viện giao diện mà app khai báo, lấy từ npm trong CI.
    await context.route('**/*',async route=>{
        const url = new URL(route.request().url());
        // Ảnh không nằm trong phạm vi coverage. Trả PNG hợp lệ cho tài nguyên ảnh
        // để không kích hoạt vòng lặp onerror khi CDN hoặc uploads không có trong CI.
        if(route.request().resourceType()==='image') {
            return route.fulfill({status:200,contentType:'image/png',body:Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jDioAAAAASUVORK5CYII=','base64')});
        }
        if (url.origin===BASE) return route.continue();
        const file = url.pathname.split('/').pop();
        const assets = {
            'bootstrap.min.css':'bootstrap/dist/css/bootstrap.min.css',
            'bootstrap.bundle.min.js':'bootstrap/dist/js/bootstrap.bundle.min.js',
            'apexcharts.min.js':'apexcharts/dist/apexcharts.min.js',
            'apexcharts.css':'apexcharts/dist/apexcharts.css'
        };
        if (assets[file]) {
            const p=path.join(__dirname,'node_modules',assets[file]);
            if(fs.existsSync(p)) return route.fulfill({path:p,contentType:file.endsWith('.css')?'text/css':'application/javascript'});
        }
        return route.abort(); // font/ảnh CDN không phải phạm vi kiểm thử.
    });
    const page = await context.newPage();
    page.setDefaultTimeout(15000);
    page.on('pageerror',e=>console.log('PAGE ERROR',String(e)));
    await page.coverage.startJSCoverage({resetOnNavigation:false,reportAnonymousScripts:false});
    return {context,page,csrf:''};
}
async function go(s,route,selector) {
    const r=await s.page.goto(BASE+route,{waitUntil:'domcontentloaded',timeout:60000});
    assert.equal(r.status(),200,route);
    assert.notEqual(new URL(s.page.url()).pathname,'/auth/login','Session unexpectedly lost');
    if(selector) await expect(s.page.locator(selector).first()).toBeVisible({timeout:20000});
    s.csrf=await s.page.locator('meta[name="csrf-token"]').getAttribute('content');
    assert.ok(s.csrf);
}
async function login(s,user,landing) {
    await s.page.goto(BASE+'/auth/login',{waitUntil:'domcontentloaded'});
    await s.page.locator('[name=username]').fill(user);
    await s.page.locator('[name=password]').fill(PASS);
    await Promise.all([s.page.waitForURL('**'+landing,{waitUntil:'domcontentloaded',timeout:30000}),s.page.locator('form button[type=submit]').click()]);
    await s.page.waitForLoadState('domcontentloaded');
    s.csrf=await s.page.locator('meta[name="csrf-token"]').getAttribute('content');
    assert.ok(s.csrf);
}
async function api(s,route,{method='GET',data,form,status=200,csrf=true,success=true}={}) {
    const headers={Accept:'application/json'};
    if(csrf && method==='POST') headers['X-CSRF-Token']=s.csrf;
    const r=await s.context.request.fetch(BASE+route,{method,headers,data,form,timeout:60000,maxRedirects:0});
    assert.equal(r.status(),status,route);
    const x=await r.json();
    if(success!==null) assert.equal(x.success,success,route+': '+JSON.stringify(x).slice(0,250));
    return x;
}
async function post(s,route,data,status=200,success=true) {return api(s,route,{method:'POST',data,status,success});}
async function form(s,route,data,status=200,success=true) {return api(s,route,{method:'POST',form:data,status,success});}
async function htmlForm(s,route,data) {
    const r=await s.context.request.post(BASE+route,{form:{...data,_csrf:s.csrf},maxRedirects:0});
    assert.ok([302,303].includes(r.status()),route);
}
async function closeModal(s,id) {
    await s.page.locator(id+' [data-bs-dismiss=modal]').first().click();
    await expect(s.page.locator(id)).toBeHidden();
}
async function capture(s) {
    const js=await s.page.coverage.stopJSCoverage();
    for(const e of js) {
        const u=new URL(e.url);
        if(u.origin!==BASE || !/^\/js\/[\w-]+\.js$/.test(u.pathname))continue;
        const file=path.join(ROOT,'web_pos/public',u.pathname.slice(1));
        assert.equal(e.source,fs.readFileSync(file,'utf8'),'Coverage source mismatch '+file);
        // V8 format; c8 merges entries with the same source path, including prior VM fixtures.
        cover.push({scriptId:String(cover.length+1),url:pathToFileURL(file).href,functions:e.functions});
    }
    await s.context.close();
}
(async()=>{
    const browser=await chromium.launch({headless:true});
    let admin,cashier,manager;
    try {
        admin=await session(browser); cashier=await session(browser); manager=await session(browser);
        const p=admin.page;
        await scenario('HTTP01 Guest blocked and bad login',async()=>{
            await api(admin,'/staff/detail/1',{status:401,success:false});
            await p.goto(BASE+'/auth/login');
            await p.locator('[name=username]').fill('ci_admin');
            await p.locator('[name=password]').fill('invalid-fixture-value');
            await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),p.locator('form button[type=submit]').click()]);
            await expect(p.locator('body')).toContainText('không chính xác');
        });
        await scenario('HTTP02 Admin login / Dashboard analytics',async()=>{
            await login(admin,'ci_admin','/dashboard');
            await go(admin,'/dashboard?days=30','.sidebar');
            await expect(p.locator('.sidebar')).toContainText('Dự Báo Bán Hàng');
            await api(admin,'/notification/index');
        });
        await scenario('HTTP03 Manager and cashier login / role restriction',async()=>{
            await login(manager,'ci_manager','/dashboard'); await login(cashier,'test_user','/pos');
            await api(cashier,'/staff/detail/90',{status:403,success:false});
            await api(cashier,'/ai/forecast',{status:403,success:false});
            await api(cashier,'/pos/model',{status:404,success:false});
            await api(admin,'/product/delete?id=1',{status:405,success:false});
            await api(cashier,'/order/createReservation',{method:'POST',data:{},csrf:false,status:403,success:false});
            await api(manager,'/staff/detail/1',{status:404,success:false});
            await api(manager,'/staff/switchBranch',{method:'POST',form:{branch_id:'1'},status:403,success:false});
        });
        await scenario('UI04 Category search, type, empty result, edit modal',async()=>{
            await go(admin,'/category','#searchInput');
            await p.locator('#searchInput').fill('Test product');
            await expect(p.locator('#resultCount')).toHaveText('1');
            await p.locator('#searchInput').fill('unknown category fixture');
            await expect(p.locator('#resultCount')).toHaveText('0');
            await expect(p.locator('#notFoundRow')).toBeVisible();
            await p.locator('#searchInput').fill('');
            await p.locator('#typeTabGroup button[data-type=ingredient]').click();
            await expect(p.locator('#resultCount')).toHaveText('1');
            await p.locator('.btn-edit-trigger[data-type=ingredient]').click();
            await expect(p.locator('#edit_name')).toHaveValue('Test ingredient');
            await closeModal(admin,'#editCategoryModal');
        });
        await scenario('HTTP05 Category create, reject duplicate, update, protect used category',async()=>{
            await htmlForm(admin,'/category/store',{type:'ingredient',category_name:'CI New Group',status:'1'});
            await go(admin,'/category','#searchInput');
            const item=p.locator('.category-row').filter({hasText:'CI New Group'});
            await expect(item).toHaveCount(1);
            const id=await item.locator('.btn-edit-trigger').getAttribute('data-id');
            await htmlForm(admin,'/category/store',{type:'ingredient',category_name:'CI New Group',status:'1'});
            await go(admin,'/category','#searchInput'); await expect(item).toHaveCount(1);
            await htmlForm(admin,'/category/update',{id,type:'ingredient',category_name:'CI Group Updated',status:'1'});
            await go(admin,'/category','#searchInput');
            await expect(p.locator('.category-row').filter({hasText:'CI Group Updated'})).toHaveCount(1);
            await htmlForm(admin,'/category/delete',{id:'1'});
            await go(admin,'/category','#searchInput'); await expect(p.locator('.category-row').filter({hasText:'Test product'})).toHaveCount(1);
            await htmlForm(admin,'/category/delete',{id});
            await go(admin,'/category','#searchInput'); await expect(p.locator('.category-row').filter({hasText:'CI Group Updated'})).toHaveCount(0);
        });
        await scenario('UI06 Warehouse filter and BOM modal',async()=>{
            await go(admin,'/product','#productTable');
            await p.locator('#searchInput').fill('Test drink');
            await expect(p.locator('#productTable tbody')).toContainText('Test drink');
            const row=p.locator('#productTable tbody tr').filter({hasText:'Test drink'}).first();
            await row.locator('.btn-recipe-trigger').click();
            await expect(p.locator('#productRecipeModal')).toBeVisible();
            await expect(p.locator('#productRecipeModal')).toContainText('Test coffee');
            await closeModal(admin,'#productRecipeModal');
            await p.locator('#ingredients-tab').click();
            await expect(p.locator('#ingredientTable')).toBeVisible();
            await expect(p.locator('#ingredientTable')).toContainText('Test coffee');
        });
        await scenario('HTTP07 Recipe validation, SKU lookup, FEFO data, product forms',async()=>{
            const r=await api(admin,'/product/getRecipe?product_id=2');
            assert.equal(r.recipes.length,1);
            await post(admin,'/product/saveRecipe',{product_id:2,items:[]},422,false);
            await post(admin,'/product/saveRecipe',{product_id:2,items:[{ingredient_id:1,quantity_required:18},{ingredient_id:2,quantity_required:25}]});
            assert.equal((await api(admin,'/product/getRecipe?product_id=2')).recipes.length,2);
            await post(admin,'/product/saveRecipe',{product_id:2,items:[{ingredient_id:1,quantity_required:18}]});
            assert.equal((await api(admin,'/product/getRecipe?product_id=2')).recipes.length,1);
            assert.equal((await api(admin,'/product/checkCode?code=T01',{success:null})).exists,true);
            assert.equal((await api(admin,'/product/checkName?name=Test%20drink',{success:null})).exists,true);
            assert.ok((await api(admin,'/product/generateSku?name=CI%20Drink',{success:null})).sku);
            assert.ok((await api(admin,'/product/getIngredientBatches?id=1')).batches.length>=2);
            await api(admin,'/product/getIngredientLogs?id=1');
            await go(admin,'/product/create','form');
            await go(admin,'/product/edit?id=2','form');
        });
        const phone='0100000090'; let cid;
        await scenario('UI08 Customer create and search with real persistence',async()=>{
            await go(admin,'/customer','#crm-customers-tbody');
            await expect(p.locator('#crm-customers-tbody')).toContainText('Test member');
            await p.locator('button[onclick="openCustomerFormModal()"]').click();
            await p.locator('#cust-form-name').fill('CI Browser Member');
            await p.locator('#cust-form-phone').fill('1234');
            await p.locator('button[onclick="saveCustomerForm()"]').click();
            await expect(p.locator('#customerFormModal')).toBeVisible();
            await p.locator('#cust-form-phone').fill(phone);
            await p.locator('#cust-form-email').fill('ci@example.invalid');
            await p.locator('button[onclick="saveCustomerForm()"]').click();
            await expect(p.locator('#customerFormModal')).toBeHidden({timeout:20000});
            await p.locator('#crm-search-input').fill(phone);
            await expect(p.locator('#crm-customers-tbody')).toContainText('CI Browser Member');
            const a=await api(admin,'/customer/getCustomers?q='+phone); assert.equal(a.customers.length,1);
            cid=Number(a.customers[0].id);
            await p.locator(`#crm-customers-tbody button[onclick="openCustomerDetail(${cid})"]`).click();
            await expect(p.locator('#detail-cust-name')).toHaveText('CI Browser Member');
            await closeModal(admin,'#customerDetailModal');
            await p.locator('#tab-rewards-btn').click(); await expect(p.locator('#crm-rewards-grid')).toBeVisible();
            await p.locator('#tab-tiers-btn').click(); await expect(p.locator('#policy-tiers-tbody')).toBeVisible();
        });
        await scenario('HTTP09 Customer duplicate, invalid phone/email, detail and loyalty',async()=>{
            assert.ok(cid,'Customer created by UI08');
            await post(admin,'/customer/saveCustomer',{customer_name:'Duplicate',phone},200,false);
            await post(admin,'/customer/saveCustomer',{customer_name:'Invalid',phone:'1234'},422,false);
            await post(admin,'/customer/saveCustomer',{customer_name:'Invalid',phone:'0100000091',email:'bad'},200,false);
            await api(admin,'/customer/getCustomerDetail?id='+cid);
            assert.equal((await post(admin,'/customer/adjustPoints',{customer_id:cid,points_delta:25})).new_points,25);
            assert.equal((await post(admin,'/customer/adjustPoints',{customer_id:cid,points_delta:-40})).new_points,0);
            await post(cashier,'/customer/adjustPoints',{customer_id:cid,points_delta:1},403,false);
            await api(admin,'/customer/getRewards');await api(admin,'/customer/getLoyaltySettings');
        });
        await scenario('UI10 Staff profile, logs and branch list',async()=>{
            await go(admin,'/staff','.sidebar');
            await expect(p.locator('body')).toContainText('CI Admin');
            await p.locator('[onclick="viewStaffDetail(1)"]').click();
            await expect(p.locator('#staffDetailModal')).toBeVisible();
            await closeModal(admin,'#staffDetailModal');
            await p.locator('[data-bs-target="#tab-audit-logs"]').click();
            await p.locator('#log-filter-keyword').fill('Cancel');
            await p.locator('[onclick="filterAuditLogs()"]').click();
            await expect(p.locator('#tab-audit-logs')).toContainText('Cancel test');
            await p.locator('[data-bs-target="#tab-branches"]').click();
            await expect(p.locator('#tab-branches')).toContainText('Test 1');
        });
        await scenario('HTTP11 Staff lock/unlock, login invalidation, branch selection',async()=>{
            await form(admin,'/staff/toggleStatus',{id:'90',status:'0'},400,false);
            await form(admin,'/staff/toggleStatus',{id:'1',status:'0'});
            await api(cashier,'/order/getShiftStatus',{status:401,success:false});
            await form(admin,'/staff/toggleStatus',{id:'1',status:'1'});
            await login(cashier,'test_user','/pos');
            assert.equal((await form(admin,'/staff/switchBranch',{branch_id:'0',scope:'report'})).branch_id,0);
            await go(admin,'/pos','#table-btn-90');
            assert.ok(await p.locator('#table-btn-91').count()===0);
            await form(admin,'/staff/switchBranch',{branch_id:'1',scope:'working'});
            await form(admin,'/staff/switchBranch',{branch_id:'1',scope:'report'});
            await api(admin,'/staff/filterLogs?module=ORDER&severity=danger&keyword=Cancel');
        });
        await scenario('UI12 POS search, channels and table selection',async()=>{
            await go(cashier,'/pos','#table-btn-90');
            const c=cashier.page;
            await expect.poll(()=>c.evaluate(()=>isShiftOpened),{timeout:15000}).toBe(true);
            await c.locator('#table-btn-90').click();
            await expect(c.locator('#selected-table-name')).toContainText('CI TABLE');
            await c.locator('#search-product').fill('Test drink');
            await c.locator('#search-product').press('End'); // DOM keyup triggers POS search.
            await expect(c.locator('[data-product-id="2"]').first()).toBeVisible();
            await c.locator('#search-product').fill(''); await c.locator('#search-product').press('End');
            await c.locator('#tab-takeaway').click(); await expect(c.locator('#takeaway-section')).toBeVisible();
            await c.locator('#tab-online').click(); await expect(c.locator('#order-type-badge')).not.toHaveText('TẠI CHỖ');
            await c.locator('#tab-dine-in').click(); await expect(c.locator('#table-section')).toBeVisible();
        });
        await scenario('UI20 POS cart quantities / payment preview',async()=>{
            await go(cashier,'/pos','#table-btn-90');
            const c=cashier.page;
            await expect.poll(()=>c.evaluate(()=>isShiftOpened),{timeout:15000}).toBe(true);
            await c.locator('#table-btn-90').click();
            await c.locator('[data-product-id="1"]').first().click();
            if(await c.locator('#productOptionModal').isVisible()){
                await c.locator('#productOptionModal [onclick="confirmAddToCart()"]').click();
                await expect(c.locator('#productOptionModal')).toBeHidden();
            }
            await expect(c.locator('#cart-items')).toContainText('Test direct');
            await expect.poll(()=>c.evaluate(()=>cart.reduce((n,x)=>n+x.qty,0))).toBe(1);
            await c.locator('#cart-items button[onclick="changeQty(0, 1)"]').click();
            await expect.poll(()=>c.evaluate(()=>cart[0].qty)).toBe(2);
            await c.locator('#cart-items button[onclick="changeQty(0, -1)"]').click();
            await expect.poll(()=>c.evaluate(()=>cart[0].qty)).toBe(1);
            await c.locator('#btn-pay-direct').click();
            await expect(c.locator('#checkoutModal')).toBeVisible();
            await expect(c.locator('#modal-pay-amount')).toContainText(/32[, .]400/);
            await c.locator('#cash-given').fill('10000');
            await expect(c.locator('#inline-payment-error')).toBeVisible();
            await c.locator('#cash-given').fill('50000');
            await expect(c.locator('#inline-payment-error')).toBeHidden();
            await expect(c.locator('#cash-change')).toContainText(/17[, .]600/);
            await closeModal(cashier,'#checkoutModal');
            await c.locator('#cart-items button[onclick="removeItem(0)"]').click();
            await expect(c.locator('#cart-items')).not.toContainText('Test direct');
            await expect(c.locator('#grand-total')).toHaveText('0 đ');
        });
        await scenario('HTTP21 Floor plan CRUD and branch boundary',async()=>{
            await post(admin,'/order/saveArea',{area_name:'CI COVERAGE AREA'});
            const areas=(await api(admin,'/order/getFloorPlan')).areas;
            const area=areas.find(x=>x.area_name==='CI COVERAGE AREA');
            assert.ok(area);
            const id=Number(area.id);
            await post(admin,'/order/saveTable',{area_id:id,table_name:'CI COVERAGE TABLE',table_type:'dine_in'});
            const t=(await api(admin,'/order/getFloorPlan')).tables.find(x=>x.table_name==='CI COVERAGE TABLE');
            assert.ok(t);
            await post(admin,'/order/saveTable',{area_id:id,table_name:'CI COVERAGE TABLE',table_type:'dine_in'},422,false);
            await post(manager,'/order/saveTable',{area_id:id,table_name:'CI FORBIDDEN',table_type:'dine_in'},403,false);
            await post(cashier,'/order/saveArea',{area_name:'CI FORBIDDEN'},403,false);
            await post(admin,'/order/deleteTable',{id:Number(t.id)});
            await post(admin,'/order/deleteArea',{id});
            assert.ok(!(await api(admin,'/order/getFloorPlan')).areas.some(x=>Number(x.id)===id));
        });
        await scenario('UI22 Manager floor plan configuration',async()=>{
            await go(admin,'/pos','#table-btn-90');
            await p.locator('[onclick="openFloorPlanConfig()"]').click();
            await expect(p.locator('#floorPlanConfigModal')).toBeVisible();
            await expect(p.locator('#floorPlanConfigModal')).toContainText('CI TABLE');
            await expect(p.locator('#floorPlanConfigModal')).toHaveAttribute('aria-busy','false');
            await p.locator('#fp-table-search').fill('CI nonexistent table');
            await expect(p.locator('#fp-table-list')).toContainText('Không có bàn phù hợp');
            await p.locator('#fp-table-search').fill('');
            await p.locator('#fp-new-area').click();
            await p.locator('#fp-area-name').fill('CI UI AREA');
            await p.locator('#fp-save-area').click();
            const areaRow=p.locator('#fp-area-list article').filter({hasText:'CI UI AREA'});
            await expect(areaRow).toBeVisible();
            await areaRow.getByRole('button',{name:'Sửa',exact:true}).click();
            await expect(p.locator('#fp-area-name')).toHaveValue('CI UI AREA');
            await p.locator('#fp-area-name').fill('CI UI AREA RENAMED');
            await p.locator('#fp-save-area').click();
            const renamed=p.locator('#fp-area-list article').filter({hasText:'CI UI AREA RENAMED'});
            await expect(renamed).toBeVisible();
            await renamed.getByRole('button',{name:'Xem bàn'}).click();
            await p.locator('#fp-new-table').click();
            await p.locator('#fp-table-name').fill('CI UI TABLE');
            await p.locator('#fp-save-table').click();
            const tableRow=p.locator('#fp-table-list article').filter({hasText:'CI UI TABLE'});
            await expect(tableRow).toBeVisible();
            await tableRow.getByRole('button',{name:'Sửa',exact:true}).click();
            await expect(p.locator('#fp-table-name')).toHaveValue('CI UI TABLE');
            await p.locator('#fp-table-name').fill('CI UI TABLE RENAMED');
            await p.locator('#fp-save-table').click();
            const renamedTable=p.locator('#fp-table-list article').filter({hasText:'CI UI TABLE RENAMED'});
            await expect(renamedTable).toBeVisible();
            await renamedTable.getByRole('button',{name:'Xóa/Khóa'}).click();
            await p.locator('#fp-confirm-no').click();
            await expect(renamedTable).toBeVisible();
            await renamedTable.getByRole('button',{name:'Xóa/Khóa'}).click();
            await p.locator('#fp-confirm-yes').click();
            await expect(renamedTable).toHaveCount(0);
            await renamed.getByRole('button',{name:'Xóa/Khóa'}).click();
            await p.locator('#fp-confirm-yes').click();
            await expect(renamed).toHaveCount(0);
            await closeModal(admin,'#floorPlanConfigModal');
        });
        await scenario('HTTP23 Reward create, validation, update and delete',async()=>{
            const payload={reward_name:'CI Extra Reward',points_required:10,min_rank:'Bronze',stock:4};
            await post(admin,'/customer/saveReward',{...payload,points_required:0},200,false);
            await post(cashier,'/customer/saveReward',payload,403,false);
            await post(admin,'/customer/saveReward',payload);
            const reward=(await api(admin,'/customer/getRewards')).rewards.find(x=>x.reward_name===payload.reward_name);
            assert.ok(reward);
            await post(admin,'/customer/saveReward',{...payload,id:Number(reward.id),points_required:15});
            assert.equal(Number((await api(admin,'/customer/getRewards')).rewards.find(x=>x.id===reward.id).points_required),15);
            await post(admin,'/customer/deleteReward',{id:Number(reward.id)});
            assert.ok(!(await api(admin,'/customer/getRewards')).rewards.some(x=>x.id===reward.id));
        });
        let booking;
        await scenario('HTTP13 Booking conflict, branch isolation, cancellation approval',async()=>{
            const d=new Date(Date.now()+3*3600000);
            const at=new Intl.DateTimeFormat('sv-SE',{timeZone:'Asia/Ho_Chi_Minh',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23'}).format(d);
            const payload={table_id:92,customer_name:'CI Booking',customer_phone:'0100000092',guest_count:2,reservation_time:at};
            booking=Number((await post(cashier,'/order/createReservation',payload)).reservation_id);
            assert.ok(booking);
            await post(cashier,'/order/createReservation',payload,200,false);
            await api(cashier,'/order/getReservations');
            await post(cashier,'/orderManage/requestReservationCancel',{reservation_id:booking,reason:'CI cancel'});
            const requests=await api(admin,'/orderManage/getReservationCancelRequests');
            const req=requests.requests.find(x=>Number(x.reservation_id)===booking);
            assert.ok(req); assert.equal(req.status,'pending');
            await post(manager,'/orderManage/reviewReservationCancelRequest',{request_id:Number(req.id),decision:'approved'},404,false);
            await post(admin,'/orderManage/reviewReservationCancelRequest',{request_id:Number(req.id),decision:'approved'});
            const hist=await api(admin,'/orderManage/getReservations');
            assert.equal(hist.reservations.find(x=>Number(x.id)===booking).status,'cancelled');
        });
        let orderId;
        await scenario('HTTP14 Checkout: correct price, insufficient stock, permission, history',async()=>{
            const shift=await api(cashier,'/order/getShiftStatus');
            assert.equal(Number(shift.shift.id),90);
            const payload={shift_id:90,order_code:'CI-SALE-01',order_type:'takeaway',items:[{id:1,name:'Test direct',qty:1,price:30000}],total_amount:30000,vat_percent:8,discount:0,final_amount:32400,customer_pay:35000,change_amount:2600,payment_method:'cash',customer_id:cid};
            await post(cashier,'/order/checkout',{...payload,points_redeemed:1},403,false);
            await post(cashier,'/order/checkout',{...payload,final_amount:1},200,false);
            await post(cashier,'/order/checkout',{...payload,order_code:'CI-SHORT',items:[{id:1,name:'Test direct',qty:999,price:30000}],total_amount:29970000,final_amount:32367600,customer_pay:32367600,change_amount:0},200,false);
            orderId=Number((await post(cashier,'/order/checkout',payload)).order_id); assert.ok(orderId);
            const list=await api(admin,'/orderManage/getOrders?date_preset=ALL&keyword=CI-SALE-01');
            assert.equal(Number(list.total_records),1);
            const detail=await api(admin,'/orderManage/getOrderDetail?id='+orderId); assert.equal(Number(detail.order.final_amount),32400);
            await api(manager,'/orderManage/getOrderDetail?id='+orderId,{success:false});
            await api(cashier,'/order/getOrderHistory');
        });
        await scenario('UI15 Orders search and cancellation tabs',async()=>{
            assert.ok(orderId);
            await go(admin,'/orderManage','#om-orders-tbody');
            await p.locator('#om-date-pills [data-preset=ALL]').click();
            await p.locator('#om-search-input').fill('CI-SALE-01');
            await expect(p.locator('#om-orders-tbody')).toContainText('CI-SALE-01',{timeout:20000});
            await p.locator(`#om-orders-tbody button[onclick="openOrderDetail(${orderId}, false)"]`).click();
            await expect(p.locator('#orderDetailModal')).toBeVisible();
            await expect(p.locator('#md-order-code')).toHaveText('CI-SALE-01');
            await closeModal(admin,'#orderDetailModal');
            await p.locator('#om-tab-cancel').click(); await expect(p.locator('#om-cancelled-orders-tbody')).toBeVisible();
            await p.locator('#om-tab-reservations').click(); await expect(p.locator('#om-pane-reservations')).toBeVisible();
        });
        await scenario('HTTP16 Refund restore and duplicate refund rejection',async()=>{
            assert.ok(orderId);
            await post(admin,'/orderManage/cancelOrder',{order_id:orderId,reason:'CI refund',stock_action:'restore'});
            await post(admin,'/orderManage/cancelOrder',{order_id:orderId,reason:'CI duplicate',stock_action:'restore'},200,false);
            const order=await api(admin,'/orderManage/getOrderDetail?id='+orderId);
            assert.ok(['cancelled','refunded'].includes(order.order.order_status));
            await api(admin,'/orderManage/getCancelledOrders');await api(admin,'/orderManage/getCancelRequests');
        });
        await scenario('HTTP17 Cashier shift close, cannot close twice',async()=>{
            const data={shift_id:90,ending_cash_actual:100000,retained_cash:100000,variance_note:'CI reconcile'};
            await post(cashier,'/order/closeShift',data);
            assert.equal((await api(cashier,'/order/getShiftStatus')).has_open_shift,false);
            await post(cashier,'/order/closeShift',data,409,false);
            await post(cashier,'/order/openShift',{shift_type:'morning',initial_cash:-1},422,false);
        });
        await scenario('UI18 AI forecast and trends / unavailable service handled',async()=>{
            await go(admin,'/ai/forecast','.sidebar');
            await api(admin,'/ai/forecastRevenue?horizon=7&history_days=90',{status:503,success:false});
            await api(admin,'/ai/forecastDemand?horizon=14&history_days=90',{status:503,success:false});
            await go(admin,'/ai/trendsDashboard','.sidebar');
            await api(admin,'/ai/trends?days=30',{status:503,success:false});
            await api(admin,'/ai/marketBasket?days=7',{status:503,success:false});
        });
        await scenario('HTTP19 Logout invalidates session',async()=>{
            await admin.page.goto(BASE+'/auth/logout');
            await expect(admin.page.locator('[name=username]')).toBeVisible();
            await api(admin,'/staff/detail/1',{status:401,success:false});
        });
    } finally {
        try { for(const s of [admin,cashier,manager].filter(Boolean)) await capture(s); }
        finally {
            await browser.close();
            const dir=process.env.NODE_V8_COVERAGE;
            if(!dir)throw Error('NODE_V8_COVERAGE missing: use coverage runner');
            fs.mkdirSync(dir,{recursive:true});
            fs.writeFileSync(path.join(dir,'coverage-'+process.pid+'-'+Date.now()+'-99.json'),JSON.stringify({result:cover,timestamp:Date.now()}));
            const output=path.join(ROOT,'coverage-results','browser-results.json');
            fs.writeFileSync(output,JSON.stringify(results,null,2));
            console.log('Browser source scripts:',cover.length,'Scenarios:',results.length,'Passed:',results.filter(x=>x.status==='PASS').length);
            if(!cover.length || results.some(x=>x.status!=='PASS'))process.exitCode=1;
        }
    }
})().catch(e=>{console.error(e);process.exitCode=1;});
