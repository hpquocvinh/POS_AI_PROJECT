// Kiểm thử trực tiếp thuật toán và payload POS; không giả định backend đã chạy.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const elements=new Map();
function node(id){if(!elements.has(id))elements.set(id,{id,innerText:'',innerHTML:'',value:'',style:{},classList:{add(){},remove(){},toggle(){},contains(){return false;}},dataset:{}});return elements.get(id);}
const source=path.resolve(__dirname,'../web_pos/public/js/pos.js');
const context=vm.createContext({window:{POS_CONFIG:{baseUrl:'http://fixture.invalid',branchId:2,userRole:'admin',toppingCatId:4}},document:{addEventListener(){},getElementById:node,querySelectorAll:()=>[]},Set,console,URL,Promise,localStorage:{getItem(){return null;}},setTimeout,clearTimeout});
vm.runInContext(fs.readFileSync(source,'utf8'),context,{filename:source});
const exec=code=>vm.runInContext(code,context);
const equal=(code,expected)=>assert.equal(exec(code),expected,code);
equal('calculateEarnedPoints(39999)',3);
equal('calculateEarnedPoints(40000,{member_rank:"Gold"})',6);
equal('calculateEarnedPoints(40000,{member_rank:"VIP"})',10);
equal('calculateEarnedPoints(-1)',0);
equal('getRankMultiplier("unknown")',1);
equal('currentOrderType="online"; calculateEarnedPoints(90000,{member_rank:"VIP"})',0);
equal('currentOrderType="takeaway"; calculateEarnedPoints(8999)',0);
equal('parseProductModifierConfig({category_id:4}).length',0);
equal('parseProductModifierConfig({modifiers_config:""}).length',0);
equal('parseProductModifierConfig({category_id:1}).length',4);
equal('parseProductModifierConfig({category_id:1})[0].options[1].extra_price',6000);
equal('parseProductModifierConfig({modifiers_config:"size,sugar,ice"})[1].options.length',5);
equal('parseProductModifierConfig({modifiers_config:JSON.stringify([{code:"size",options:[{label:"XL",extra_price:8000}]}])})[0].options[0].extra_price',8000);
equal('escapeHtmlPOS("<img onerror=1>&\\"")','&lt;img onerror=1&gt;&amp;&quot;');
equal('removeVietnameseTones("Cà phê sữa đá")','ca phe sua da');
console.log('PASS POS loyalty rules, online exclusion, modifiers, Vietnamese search and XSS escaping');
