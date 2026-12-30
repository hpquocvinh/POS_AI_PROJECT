const fs=require('fs'),path=require('path'),{spawnSync}=require('child_process');
const root=path.resolve(__dirname,'../..'), tests=path.join(root,'tests'), out=path.join(root,'coverage-results');
fs.mkdirSync(out,{recursive:true});
let failed=false;
for(const name of fs.readdirSync(tests).filter(f=>/^verify_.*\.cjs$/.test(f)).sort()){
    const r=spawnSync(process.execPath,['--require',path.join(__dirname,'js_preload.cjs'),path.join(tests,name)],{cwd:root,encoding:'utf8'});
    fs.writeFileSync(path.join(out,name+'.txt'),(r.stdout||'')+(r.stderr||''));
    console.log(name,r.stdout,r.stderr);failed ||= r.status!==0;
}
if(process.env.POS_RUN_WEB_FIXTURE==='1'){
    const r=spawnSync('python',[path.join(__dirname,'run_web.py')],{cwd:root,stdio:'inherit'});
    failed ||= r.status!==0;
}
process.exitCode=failed?1:0;
