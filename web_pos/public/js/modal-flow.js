// Bootstrap chỉ hỗ trợ một modal tại một thời điểm. Chờ hidden trước modal tiếp theo.
(()=> {
 let active=null,pending=null,phase='idle';
 document.addEventListener('show.bs.modal',e=>{
  const el=e.target;
  if(active&&active!==el){
   e.preventDefault();pending={el,trigger:e.relatedTarget};
   if(phase==='open')bootstrap.Modal.getInstance(active)?.hide();
   return;
  }
  active=el;phase='opening';
 });
 document.addEventListener('shown.bs.modal',e=>{
  if(e.target!==active)return;phase='open';
  if(pending)bootstrap.Modal.getInstance(active)?.hide();
 });
 document.addEventListener('hide.bs.modal',e=>{if(e.target===active)phase='closing';});
 document.addEventListener('hidden.bs.modal',e=>{
  if(active!==e.target)return;
  active=null;phase='idle';const next=pending;pending=null;
  if(next)queueMicrotask(()=>bootstrap.Modal.getOrCreateInstance(next.el).show(next.trigger));
 });
 // Thông báo không chặn nghiệp vụ; thông báo lỗi trong form vẫn để người dùng đọc.
 window.smartNotice=(message,title='Thông báo',type='info')=>{
  const tone=({success:'success',warning:'warning',danger:'danger',error:'danger',info:'info'})[type]||'info';
  const modal=active&&active.classList.contains('show')?active:null;
  if(modal&&modal.id!=='globalSaasModal'&&modal.id!=='customAlertModal'){
   const body=modal.querySelector('.modal-body');
   if(body){let notice=body.querySelector('.r5-inline-notice');if(!notice){notice=document.createElement('div');body.prepend(notice);}notice.className='r5-inline-notice alert alert-'+tone;notice.setAttribute('role','status');notice.textContent=title+': '+message;return;}
  }
  let host=document.querySelector('.r5-notice-stack');if(!host){host=document.createElement('div');host.className='r5-notice-stack';host.setAttribute('aria-live','polite');document.body.append(host);}
  const item=document.createElement('div');item.className='alert alert-'+tone+' alert-dismissible';const heading=document.createElement('strong');heading.textContent=title;const detail=document.createElement('div');detail.className='small mt-1';detail.textContent=message;
  const close=document.createElement('button');close.className='btn-close';close.type='button';close.setAttribute('aria-label','Đóng');close.onclick=()=>item.remove();item.append(heading,detail,close);host.append(item);
  while(host.children.length>3)host.firstElementChild.remove();
  if(tone==='success'||tone==='info')setTimeout(()=>item.remove(),6000);
 };
})();
