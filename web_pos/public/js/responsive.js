// Sidebar dùng chung; bảng kho mở menu ngoài vùng cuộn để không mất nút thao tác.
document.addEventListener('DOMContentLoaded',()=>{
 const body=document.body,toggle=document.getElementById('r5-sidebar-toggle'),scrim=document.getElementById('r5-nav-scrim');
 if(!toggle||!scrim)return;
 const mobile=matchMedia('(max-width: 991px)');
 function close(){body.classList.remove('r5-sidebar-open');scrim.hidden=true;toggle.setAttribute('aria-expanded','false');}
 function sync(){close();body.classList.remove('r5-sidebar-closed');toggle.setAttribute('aria-expanded',String(!mobile.matches));}
 sync();mobile.addEventListener('change',sync);
 toggle.addEventListener('click',()=>{if(mobile.matches){if(body.classList.contains('r5-sidebar-open'))close();else{body.classList.add('r5-sidebar-open');scrim.hidden=false;toggle.setAttribute('aria-expanded','true');}}else{const closed=body.classList.toggle('r5-sidebar-closed');toggle.setAttribute('aria-expanded',String(!closed));}});
 scrim.addEventListener('click',close);document.addEventListener('keydown',e=>{if(e.key==='Escape'&&mobile.matches)close();});
 let opened=null;
 document.addEventListener('shown.bs.dropdown',e=>{
  const btn=e.target, menu=btn.parentElement?.querySelector('.r5-warehouse-menu');if(!menu)return;
  opened=btn;const b=btn.getBoundingClientRect(),m=menu.getBoundingClientRect();
  menu.style.left=Math.max(10,Math.min(b.right-m.width,innerWidth-m.width-10))+'px';
  menu.style.top=Math.max(10,Math.min(b.bottom+5,innerHeight-m.height-10))+'px';
 });
 document.addEventListener('hidden.bs.dropdown',()=>{opened=null;});
 const closeDropdown=e=>{if(opened&&!e.target?.closest?.('.r5-warehouse-menu'))bootstrap.Dropdown.getInstance(opened)?.hide();};
 document.addEventListener('scroll',closeDropdown,true);window.addEventListener('resize',closeDropdown);
 const gate=document.querySelector('.r5-desktop-only');
 if(gate && location.pathname.match(/\/pos\/?$/i) && matchMedia('(max-width:767px)').matches){
  // Khi xoay trở lại màn hình lớn, tải lại để khởi tạo luồng POS một lần.
  matchMedia('(max-width:767px)').addEventListener('change',e=>{if(!e.matches)location.reload();},{once:true});
 }
});
