const fs=require('fs'),vm=require('vm'),assert=require('assert');
const root=require('path').resolve(__dirname,'../web_pos')+'/';
const tick=()=>new Promise(r=>setImmediate(r));
async function dashboard(){
 const nodes={},calls=[],charts=[];
 const elem=id=>nodes[id]??={id,innerHTML:'',disabled:false,addEventListener(n,f){this[n]=f}};
 const document={getElementById:elem,addEventListener(){}};
 const fixtures={
  trends:{status:'ok',orders:50,peak_hours:[{hour:18,orders:22}],top_products:[{product_name:'Tiramisu',quantity:10}],sales_channels:[{order_type:'dine_in',order_count:50}],cancellation:{rate_percent:0,total_orders:50,cancelled_or_refunded:0},menu_engineering:[{product_name:'Bánh',menu_category:'dog',gross_margin_per_unit:1000}]},
  marketBasket:{status:'ok',suggestions:[{products:['A','B'],recommended_when:'A',support:.3,confidence:.8,lift:1.5,transactions_together:15}],thresholds:{min_support:.01,min_confidence:.25,lift:'> 1'}},
  forecastRevenue:{status:'ok',observations:84,predictions:[{date:'2026-12-29',predicted:100000},{date:'2026-12-30',predicted:200000}],metrics:{mae:50000,mape:150}},
  forecastDemand:{status:'ok',near_expiry_exclusion_days:3,product_forecasts:[{product_name:'A',branch_id:1,status:'ok',metrics:{mae:1,mape:2}}],ingredient_reorder_suggestions:[{ingredient_name:'Sữa',branch_id:1,unit:'ml',forecast_demand:200,usable_stock_excluding_near_expiry:100,suggested_reorder:100},{ingredient_name:'Trà',branch_id:1,unit:'gam',forecast_demand:30,usable_stock_excluding_near_expiry:50,suggested_reorder:0}],missing_bom_products:[{product_name:'C'}],limitations:[]}
 };
 let failure='';
 const ctx={window:{smartDashboardAI:{base:'http://test',branch:1,days:15}},document,URLSearchParams,ApexCharts:class{constructor(e,o){charts.push([e.id,o]);}render(){return Promise.resolve()}destroy(){}},fetch:async url=>{calls.push(url);let ep=url.split('/ai/')[1].split('?')[0];return {ok:ep!==failure,json:async()=>ep===failure?{success:false,message:'API không sẵn sàng'}:{success:true,data:fixtures[ep],source_database:'pos_ai_db'}}}};
 vm.runInNewContext(fs.readFileSync(root+'public/js/ai-business.js','utf8'),ctx);ctx.SmartBusinessAI=ctx.window.SmartBusinessAI;vm.runInNewContext(fs.readFileSync(root+'public/js/dashboard.js','utf8'),ctx);
 elem('dash-ai-trends').value='15';elem('dash-ai-history').value='180';elem('dash-ai-horizon').value='30';
 await elem('btnAiTrends').click();assert(elem('aiBasketResult').innerHTML.includes('A + B'));assert(elem('aiTrendsResult').innerHTML.includes('Dog'));assert(calls.every(x=>x.includes('days=15')));
 await elem('btnAiForecast').click();
 assert(calls.slice(-2).every(x=>x.includes('history_days=180')&&x.includes('horizon=30')));
 assert(elem('aiRevenueResult').innerHTML.includes('300.000'));assert(elem('aiRevenueResult').innerHTML.includes('Sai số phần trăm cao'));
 assert(elem('aiDemandResult').innerHTML.includes('Nhập 100 ml'));assert(elem('aiDemandResult').innerHTML.includes('Đủ theo dự báo'));assert(elem('aiDemandResult').innerHTML.includes('chưa bao phủ'));
 assert(charts.some(x=>x[0]==='dashboardAiRevenueChart'));
 assert(!Object.values(nodes).some(n=>n.innerHTML.includes('pos_ai_db')));
 failure='forecastDemand';await elem('btnAiForecast').click();assert(elem('aiRevenueResult').innerHTML.includes('300.000'));assert(elem('aiDemandResult').innerHTML.includes('không sẵn sàng'));
 failure='forecastRevenue';await elem('btnAiForecast').click();assert(elem('aiRevenueResult').innerHTML.includes('không sẵn sàng'));assert(elem('aiDemandResult').innerHTML.includes('Nhập 100 ml'));
 failure='';fixtures.forecastDemand={status:'insufficient_data',product_forecasts:[],ingredient_reorder_suggestions:[]};await elem('btnAiForecast').click();assert(elem('aiDemandResult').innerHTML.includes('chưa thể kết luận'));assert(!elem('aiDemandResult').innerHTML.includes('Chưa có mục cần nhập thêm'));
 fixtures.marketBasket={status:'no_recommendations',message:'Chưa đạt ngưỡng',observed_pairs:[{products:['A','B'],support:.2,confidence:.2,lift:.7}]};await elem('btnAiTrends').click();assert(elem('aiBasketResult').innerHTML.includes('không phải gợi ý'));
 console.log('PASS: dashboard charts, filter, combo distinction, independent forecast failures, reorder priorities and no false success when missing data');
}
async function notifications(){
 const nodes={},nav={},calls=[],dest=[];
 class Node {
  constructor(){this.children=[];this.textContent='';this.dataset={};this.classList={toggle:(c,v)=>this.hide=v,remove:()=>{},add:()=>{}}}
  append(...x){this.children.push(...x)} replaceChildren(...x){this.children=x} addEventListener(n,f){this[n]=f} setAttribute(n,v){this[n]=v}
 }
 const elem=id=>nodes[id]??=new Node();
 elem('r3-notifications').dataset={base:'http://test',role:'admin',branch:'1'};
 const group=(total,active,items=[])=>({total,active_total:active,items});
 let groups={orders:group(2,1,[{id:2,branch_id:2,branch_name:'CN2',title:'HD02'}]),reservations:group(1,1,[{id:1,branch_id:1,title:'Bàn 01'}]),low_stock:group(1,1,[{id:5,branch_id:1,title:'Sữa',quantity:0,minimum:1,unit:'ml'}]),expired:group(0,0),expiring:group(0,0),audit:group(1,1,[{branch_id:1,title:'Cảnh báo'}])};
 let fail=false;
 const document={getElementById:elem,createElement:()=>new Node(),createTextNode:String,querySelectorAll:s=>[nav[s]??=new Node()],addEventListener(){},hidden:false};
 const ctx={document,window:{},URLSearchParams,FormData:class{append(k,v){this[k]=v}},location:{assign:x=>dest.push(x)},localStorage:{setItem(){}},setTimeout:()=>1,clearTimeout(){},setInterval(){},fetch:async (url,opt)=>{calls.push([url,opt]);return {ok:!fail,json:async()=>url.includes('switchBranch')?{success:true}:{success:!fail,groups}}}};
 vm.runInNewContext(fs.readFileSync(root+'public/js/notifications.js','utf8'),ctx);await tick();
 assert.equal(elem('r3-bell-count').textContent,'5');assert.equal(nav['[data-notice-count="orders"]'].textContent,'3');assert.equal(nav['[data-notice-count="active_orders"]'].textContent,'1');
 const all=elem('r3-notice-list').children[0].children.at(-1).children[0]; all.click();await tick();assert(calls.at(-1)[0].includes('group=orders'));assert.equal(dest.length,0);
 const back=elem('r3-notice-list').children[0];back.click();await tick();
 const first=elem('r3-notice-list').children[0].children[1];await first.click();assert.equal(calls.at(-1)[1].body.branch_id,'2');assert.equal(dest[0],'http://test/orderManage?tab=cancel');
 groups.orders=group(0,0);await ctx.window.refreshSmartNotices();assert.equal(elem('r3-bell-count').textContent,'3');assert.equal(nav['[data-notice-count="active_orders"]'].hide,true);
 fail=true;await ctx.window.refreshSmartNotices();assert.equal(elem('r3-bell-count').textContent,'3');assert(elem('r3-notice-status').textContent.includes('lần trước'));
 console.log('PASS: notification totals, active branch tab counts, branch-aware navigation, updates and nonzero stale state on API failure');
}
(async()=>{await dashboard();await notifications()})().catch(e=>{console.error(e);process.exit(1)});
