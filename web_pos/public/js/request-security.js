// Token phiên chỉ gửi đến đường dẫn cùng origin; không gửi đến CDN hay dịch vụ ngoài.
(() => {
    const token=document.querySelector('meta[name="csrf-token"]')?.content;
    if(!token) return;
    const nativeFetch=window.fetch.bind(window);
    window.fetch=(input,init={})=>{
        const url=new URL(input instanceof Request?input.url:String(input),location.href);
        const method=(init.method||(input instanceof Request?input.method:'GET')).toUpperCase();
        const posBranch=window.POS_CONFIG?.branchId;
        if(url.origin===location.origin && (method==='POST' || (posBranch && /\/order\//i.test(url.pathname)))){
            const headers=new Headers(init.headers||(input instanceof Request?input.headers:undefined));
            if(method==='POST') headers.set('X-CSRF-Token',token);
            if(posBranch && /\/order\//i.test(url.pathname)) headers.set('X-POS-Branch',String(posBranch));
            headers.set('Accept','application/json');
            return nativeFetch(input,{...init,headers});
        }
        return nativeFetch(input,init);
    };
    const prepare=form=>{
        if(!form||form.method.toLowerCase()!=='post'||new URL(form.action,location.href).origin!==location.origin)return;
        let field=form.querySelector('input[name="_csrf"]');
        if(!field){field=document.createElement('input');field.type='hidden';field.name='_csrf';form.append(field);}
        field.value=token;
    };
    document.addEventListener('submit',event=>prepare(event.target),true);
    document.addEventListener('DOMContentLoaded',()=>document.querySelectorAll('form').forEach(prepare));
    window.smartPostForm=(url,fields={})=>{
        const form=document.createElement('form');form.method='post';form.action=url;form.hidden=true;
        for(const [name,value] of Object.entries(fields)){const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;form.append(input);}
        document.body.append(form);prepare(form);form.requestSubmit();
    };
})();
