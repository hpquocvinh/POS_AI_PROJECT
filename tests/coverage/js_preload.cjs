// Các fixture dùng vm.runInContext; gắn tên tệp thật để V8 ghi đúng nguồn.
const fs=require('fs'), path=require('path'), vm=require('vm');
const root=path.resolve(__dirname,'../../web_pos/public/js');
const bySource=new Map(fs.readdirSync(root).filter(f=>f.endsWith('.js')).map(f=>[fs.readFileSync(path.join(root,f),'utf8'),path.join(root,f)]));
for (const [method,index] of [['runInContext',2],['runInNewContext',2],['runInThisContext',1]]) {
    const original=vm[method];
    vm[method]=function(code,...rest) {
        const filename=bySource.get(code), x=index-1;
        if(filename) rest[x]=typeof rest[x]==='string'?{filename}: {...(rest[x]||{}), filename};
        return original.call(this, code,...rest);
    };
}
