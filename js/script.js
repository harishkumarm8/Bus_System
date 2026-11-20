'use strict';
const sidebar = document.querySelector('#sidebar');
const menuButton = document.querySelector('.menu-button');
const mobileMenu = window.matchMedia('(max-width: 767px)');
const backdrop = document.createElement('button');
backdrop.className = 'sidebar-backdrop';
backdrop.setAttribute('aria-label', 'Close navigation');
backdrop.hidden = true;
if(sidebar) document.body.append(backdrop);
function setMenu(open) {
  open = open && mobileMenu.matches;
  sidebar?.classList.toggle('open', open);
  if(sidebar) sidebar.inert = mobileMenu.matches && !open;
  menuButton?.setAttribute('aria-expanded', String(open));
  backdrop.hidden = !open;
  document.body.classList.toggle('menu-open', open);
}
menuButton?.addEventListener('click', () => setMenu(!sidebar?.classList.contains('open')));
backdrop.addEventListener('click', () => setMenu(false));
document.addEventListener('keydown', event => { if(event.key === 'Escape'){setMenu(false);menuButton?.focus();} });
mobileMenu.addEventListener('change', () => setMenu(false));
setMenu(false);

document.querySelectorAll('.edit-student').forEach(button => {
  button.addEventListener('click', () => {
    const student = JSON.parse(button.dataset.student);
    ['student_id', 'bus_no', 'bus_status'].forEach(field => {
      document.getElementById('edit-' + field).value = student[field] ?? '';
    });
    document.getElementById('edit-bus_status').value=student.bus_status==='Not available'?'Inactive':student.bus_status;
    document.getElementById('edit-unavailable_reason').value=student.unavailable_reason || '';
    document.getElementById('edit-unavailable_note').value=student.unavailable_note || '';
    setUnavailable(Boolean(student.unavailable_reason) || student.bus_status==='Not available');
    updateDropPoints(student.drop_point ?? '');
    document.getElementById('edit-name').textContent = student.student_name;
  });
});
document.querySelectorAll('form[method="post"]').forEach(form => {
  form.addEventListener('submit', event => {
    if (form.dataset.submitting) { event.preventDefault(); return; }
    form.dataset.submitting = 'true';
    // Keep submit buttons enabled so the clicked attendance status is submitted.
    form.querySelectorAll('button[type="submit"], button:not([type])').forEach(button => button.setAttribute('aria-busy', 'true'));
  });
});
window.addEventListener('pageshow', () => {
  document.querySelectorAll('form').forEach(form => delete form.dataset.submitting);
  document.querySelectorAll('[aria-busy]').forEach(button => button.removeAttribute('aria-busy'));
});

// Submit filters on selection, and search after a short typing pause.
document.querySelectorAll('form.auto-filter').forEach(form => {
  let timer;
  const submit = () => { clearTimeout(timer); if (form.reportValidity()) { form.requestSubmit(); } };
  form.querySelectorAll('select,input[type="date"]').forEach(input => input.addEventListener('change', submit));
  form.querySelector('[name="q"]')?.addEventListener('input', event => { if (event.isComposing) return; clearTimeout(timer); timer = setTimeout(submit, 500); });
  form.querySelector('[name="q"]')?.addEventListener('compositionend', () => { clearTimeout(timer); timer = setTimeout(submit, 500); });
});

// Repeatable route stops and staff assignments.
document.querySelectorAll('.repeat-list').forEach(list => {
  const add = document.querySelector('[data-list="' + list.id + '"]');
  const refresh = () => {
    const rows = [...list.querySelectorAll('.repeat-row')];
    rows.forEach((row, index) => {
      const label = (list.id === 'drop-point-list' ? 'Drop point ' : 'Staff in charge ') + (index + 1);
      row.querySelector('.row-label').textContent = label;
      row.querySelector('.remove-row').setAttribute('aria-label', 'Remove ' + label.toLowerCase());
    });
    add.disabled = rows.length >= Number(list.dataset.max);
  };
  add.addEventListener('click', () => {
    const rows = list.querySelectorAll('.repeat-row');
    if (rows.length >= Number(list.dataset.max)) return;
    const last = rows[rows.length - 1].querySelector('input,select');
    if (!last.value.trim()) { last.focus(); last.reportValidity(); return; }
    const row = rows[0].cloneNode(true);
    row.querySelector('input,select').value = '';
    list.append(row);refresh();row.querySelector('input,select').focus();
  });
  list.addEventListener('click', event => {
    const remove = event.target.closest('.remove-row');
    if (!remove) return;
    const row = remove.closest('.repeat-row');
    if (list.children.length === 1) row.querySelector('input,select').value = '';
    else row.remove();
    refresh();list.querySelector('input,select').focus();
  });
  refresh();
});

function updateDropPoints(selected = '') {
  const bus = document.getElementById('edit-bus_no');
  const drop = document.getElementById('edit-drop_point');
  if (!bus || !drop) return;
  const routes = JSON.parse(bus.dataset.routes || '{}');
  const points = routes[bus.value] || [];
  drop.replaceChildren(new Option(bus.value ? 'Select a drop point' : 'Select a bus first', ''));
  points.forEach(point => drop.add(new Option(point, point)));
  drop.value = points.includes(selected) ? selected : '';
  document.getElementById('route-help').textContent = points.length ? 'Transport details can be edited in every bus status.' : 'Add drop points for this bus on the Add bus page, then select one here.';
}
document.getElementById('edit-bus_no')?.addEventListener('change', () => updateDropPoints());
// Decorative field icons supplement accessible text labels.
function decorateLabels(root = document) {
  root.querySelectorAll('label').forEach(label => {
    if (label.querySelector('.field-icon')) return;
    const field = label.querySelector('input,select') || document.getElementById(label.htmlFor);
    const name = field?.name || '';
    const icon = /phone/.test(name) ? 'telephone' : /drop/.test(name) ? 'geo-alt' : /bus/.test(name) ? 'bus-front' : /staff|faculty|username|driver_name/.test(name) ? 'person' : /date|year/.test(name) ? 'calendar3' : /dept/.test(name) ? 'buildings' : /password|token/.test(name) ? 'lock' : /status|access/.test(name) ? 'check-circle' : 'search';
    const image = document.createElement('i');image.className = 'bi bi-' + icon + ' field-icon';image.setAttribute('aria-hidden','true');label.prepend(image);
  });
}
decorateLabels();

function setUnavailable(active) {
 const flag=document.getElementById('edit-not_available');if(!flag)return;
 flag.value=active?'1':'0';
 document.getElementById('unavailable-toggle').setAttribute('aria-pressed',String(active));
 document.getElementById('unavailable-toggle').classList.toggle('btn-primary',active);
 document.getElementById('unavailable-fields').hidden=!active;
 const reason=document.getElementById('edit-unavailable_reason');reason.required=active;reason.disabled=!active;
 const other=active && reason.value==='Others';
 document.getElementById('unavailable-note-wrap').hidden=!other;
 const note=document.getElementById('edit-unavailable_note');note.required=other;note.disabled=!other;
 if(active)document.getElementById('edit-bus_status').value='Inactive';
}
document.getElementById('unavailable-toggle')?.addEventListener('click',()=>setUnavailable(document.getElementById('edit-not_available').value!=='1'));
document.getElementById('edit-unavailable_reason')?.addEventListener('change',()=>setUnavailable(true));
document.getElementById('edit-bus_status')?.addEventListener('change',()=>{if(document.getElementById('edit-bus_status').value==='Active')setUnavailable(false);});

// Staff announcements: escaped DOM text, bounded polling, no browser data storage.
if (location.pathname.endsWith('/staff.php')) {
 let notificationToken='';let notificationTimer=null;
 async function checkNotifications(){
  if(document.hidden)return;
  try{
   const response=await fetch('staff.php?action=notification_feed',{credentials:'same-origin',headers:{Accept:'application/json'}});
   if(!response.ok || !response.headers.get('content-type')?.includes('application/json'))return;
   const data=await response.json();const notice=data.notification;if(!notice)return;
   const token=notice.key+':'+notice.revision;if(token===notificationToken)return;notificationToken=token;
   clearTimeout(notificationTimer);document.querySelector('.notification-toast')?.remove();
   const toast=document.createElement('aside');toast.className='notification-toast';toast.setAttribute('role','status');toast.setAttribute('aria-live','polite');
   const close=document.createElement('button');close.type='button';close.className='notification-close';close.setAttribute('aria-label','Dismiss notification');
   let dismissed=false;
   const dismiss=()=>{if(dismissed)return;dismissed=true;clearTimeout(notificationTimer);toast.remove();const body=new URLSearchParams({csrf:document.body.dataset.notificationCsrf,token});fetch('staff.php?action=notification_ack',{method:'POST',credentials:'same-origin',body}).catch(()=>{});};
   close.addEventListener('click',dismiss);
   const title=document.createElement('strong');title.textContent=notice.title;
   const message=document.createElement('p');message.textContent=notice.message;
   const link=document.createElement('a');link.href='staff.php?action=notifications';link.textContent='View notifications';
   toast.append(close,title,message,link);document.body.append(toast);notificationTimer=setTimeout(dismiss,15000);
  }catch(error){/* Keep attendance usable during connection interruptions. */}
 }
 setTimeout(checkNotifications,1500);setInterval(checkNotifications,60000);
}

const staffSearch=document.getElementById('staff-assignment-search');
const staffList=document.getElementById('staff-incharge-list');
if(staffSearch && staffList){
 const original=[...staffList.querySelector('select').options].filter(o=>o.value).map(o=>({value:o.value,label:o.text}));
 function filterStaff(){
  const term=staffSearch.value.trim().toLocaleLowerCase();
  const matches=original.filter(o=>o.label.toLocaleLowerCase().includes(term));
  staffList.querySelectorAll('select').forEach(select=>{
   const chosen=select.value;
   const options=matches.slice();const selected=original.find(o=>o.value===chosen);
   if(selected && !options.some(o=>o.value===chosen))options.unshift(selected);
   select.replaceChildren(new Option(matches.length?'Select faculty':'No matching staff',''),...options.map(o=>new Option(o.label,o.value)));
   select.value=chosen;
  });
  document.getElementById('staff-search-feedback').textContent=term?matches.length+' matching staff':'';
 }
 staffSearch.addEventListener('input',filterStaff);
 new MutationObserver(filterStaff).observe(staffList,{childList:true});
}
