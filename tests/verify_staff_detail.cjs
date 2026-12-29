const fs=require('fs'),vm=require('vm'),assert=require('node:assert/strict'),path=require('path');
const body={innerHTML:''}, title={textContent:''}, responses=[], requests=[];
const document={querySelector:()=>({content:'http://demo.local///'}),getElementById:id=>id==='detail-staff-title'?title:body,addEventListener(){}};
const ctx={document,window:{},console,URLSearchParams,Number,fetch:async(url,opts)=>{requests.push([url,opts]);return responses.shift()}};
vm.createContext(ctx);
vm.runInContext(fs.readFileSync(path.join(__dirname,'../web_pos/public/js/staff.js'),'utf8'),ctx);
vm.runInContext('detailModalInstance={show(){}}',ctx);
async function run(){
 responses.push({ok:true,json:async()=>({success:true,data:{fullname:'Nhan vien A',staff_code:'NV1',stats:{completed_orders:5,total_sales:500},recent_logs:[{summary:'<img onerror=alert(1)>',severity:'danger',module:'staff'}],recent_shifts:[{shift_name:'Ca sang',status:'closed'}]}})});
 await vm.runInContext('viewStaffDetail(1)',ctx);
 assert.equal(requests[0][0],'http://demo.local/staff/detail?id=1');
 assert.equal(requests[0][1].headers.Accept,'application/json');
 assert.match(title.textContent,/Nhan vien A/);assert.match(body.innerHTML,/Ca sang/);
 assert.match(body.innerHTML,/&lt;img/);assert.doesNotMatch(body.innerHTML,/<img onerror/);
 responses.push({ok:false,json:async()=>({success:false,message:'Không có quyền <test>'})});
 await vm.runInContext('viewStaffDetail(2)',ctx);
 assert.match(body.innerHTML,/Không có quyền &lt;test&gt;/);assert.equal(title.textContent,'Hồ Sơ Nhân Viên');
 responses.push({ok:true,json:async()=>({success:true,data:{fullname:'Mới'}})});
 await vm.runInContext('viewStaffDetail(3)',ctx);
 assert.match(body.innerHTML,/Chưa có lịch sử ca/);
 responses.push({ok:false,json:async()=>{throw Error('HTML error page')}});
 await vm.runInContext('viewStaffDetail(4)',ctx);
 assert.match(body.innerHTML,/Chưa thể tải hồ sơ/);
 console.log('PASS: staff detail URL, JSON response, empty data, refused response, HTML error, escaped audit text');
}
run().catch(e=>{console.error(e);process.exitCode=1});
