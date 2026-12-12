'use strict';
const dock = document.querySelector('.mobile-dock');
if (dock) {
  const mobile = window.matchMedia('(max-width: 767px)');
  const workspace = document.querySelector('.workspace');
  const theme = document.getElementById('theme-toggle');
  const logout = document.querySelector('.mobile-header-logout');
  const credits = document.querySelector('.developer-credits');
  const themeHome = theme.parentElement;
  const logoutHome = logout.parentElement;
  const creditsHome = credits.parentElement;
  const profileActions = document.querySelector('.profile-logout');

  function selectTab(tab) {
    for (const item of dock.querySelectorAll('[data-tab]')) {
      if (item.dataset.tab === tab) item.setAttribute('aria-current', 'page');
      else item.removeAttribute('aria-current');
    }
  }

  const moreButton = dock.querySelector('.mobile-dock-more');
  const moreMenu = document.getElementById('mobile-more-menu');
  const moreBackdrop = document.getElementById('mobile-more-backdrop');
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const radialCloseMs = 360;
  let closeTimer = null;

  function setMoreAppearance(icon, label) {
    if (!moreButton) return;
    const defaultIcon = moreButton.dataset.defaultIcon || 'grid';
    const defaultLabel = moreButton.dataset.defaultLabel || 'More';
    const nextIcon = icon || defaultIcon;
    const nextLabel = label || defaultLabel;
    const isDestination = Boolean(icon && label);
    const iconEl = moreButton.querySelector('i');
    const labelEl = moreButton.querySelector('span');
    if (iconEl) iconEl.className = 'bi bi-' + nextIcon;
    if (labelEl) labelEl.textContent = nextLabel;
    moreButton.classList.toggle('has-active-destination', isDestination);
    moreButton.setAttribute('aria-label', isDestination ? nextLabel + ' (More menu)' : defaultLabel);
  }

  function setMoreOpen(open, returnFocus = false, afterClose = null) {
    if (!moreButton || !moreMenu || !moreBackdrop) return;
    clearTimeout(closeTimer);
    moreMenu.classList.remove('is-closing');
    if (open) {
      moreButton.setAttribute('aria-expanded', 'true');
      moreMenu.hidden = false;
      moreBackdrop.hidden = false;
      void moreMenu.offsetWidth;
      moreMenu.classList.add('open');
      moreBackdrop.classList.add('open');
    } else {
      const wasOpen = moreButton.getAttribute('aria-expanded') === 'true' || moreMenu.classList.contains('open');
      moreButton.setAttribute('aria-expanded', 'false');
      moreMenu.classList.remove('open');
      moreBackdrop.classList.remove('open');
      if (reduceMotion.matches || !wasOpen) {
        moreMenu.hidden = true;
        moreBackdrop.hidden = true;
        if (afterClose) afterClose();
      } else {
        moreMenu.classList.add('is-closing');
        closeTimer = setTimeout(() => {
          moreMenu.classList.remove('is-closing');
          moreMenu.hidden = true;
          moreBackdrop.hidden = true;
          if (afterClose) afterClose();
        }, radialCloseMs);
      }
      if (returnFocus) moreButton.focus({ preventScroll: true });
    }
  }

  if (moreButton && moreMenu && moreBackdrop) {
    moreButton.addEventListener('click', event => {
      event.stopPropagation();
      if (moreMenu.classList.contains('is-navigating')) return;
      setMoreOpen(moreButton.getAttribute('aria-expanded') !== 'true');
    });
    moreBackdrop.addEventListener('click', () => {
      if (!moreMenu.classList.contains('is-navigating')) setMoreOpen(false);
    });
    moreMenu.addEventListener('click', event => {
      const item = event.target.closest('a.radial-item');
      if (!item) return;
      if (moreMenu.classList.contains('is-navigating') || moreButton.getAttribute('aria-expanded') !== 'true') {
        event.preventDefault();
        return;
      }
      if (event.defaultPrevented || event.button !== 0 ||
          event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        setMoreOpen(false);
        return;
      }
      event.preventDefault();
      moreMenu.classList.add('is-navigating');
      for (const link of moreMenu.querySelectorAll('a.radial-item')) {
        const current = link === item;
        link.classList.toggle('active', current);
        if (current) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
      }
      setMoreAppearance(item.dataset.icon, item.dataset.label);
      selectTab('more');
      const targetHref = item.getAttribute('href');
      setMoreOpen(false, false, () => {
        moreMenu.classList.remove('is-navigating');
        if (targetHref) location.assign(targetHref);
      });
    });
    document.addEventListener('click', event => {
      if (moreButton.getAttribute('aria-expanded') === 'true' &&
          !moreMenu.contains(event.target) && !moreButton.contains(event.target)) {
        setMoreOpen(false);
      }
    });
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape' && moreButton.getAttribute('aria-expanded') === 'true') {
        setMoreOpen(false, true);
      }
    });
  }

  dock.addEventListener('click', event => {
    const link = event.target.closest('a[data-tab]');
    if (!mobile.matches || !link || event.defaultPrevented || event.button !== 0 ||
        event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

    setMoreOpen(false);
    if (!link.hash) {
      setMoreAppearance('', '');
      selectTab(link.dataset.tab);
    }
  });

  function syncNavigation() {
    setMoreOpen(false);
    const panel = mobile.matches && ['#profile'].includes(location.hash)
      ? document.querySelector(location.hash) : null;
    if (moreButton) {
      moreMenu?.classList.remove('is-navigating');
      if (panel) setMoreAppearance('', '');
      else setMoreAppearance(moreButton.dataset.activeIcon, moreButton.dataset.activeLabel);
    }
    if (mobile.matches && theme.parentElement === themeHome) {
      document.querySelector('.mobile-theme-setting').append(theme);
      profileActions.append(credits, logout);
    } else if (!mobile.matches && theme.parentElement !== themeHome) {
      themeHome.prepend(theme);
      logoutHome.append(logout);
      creditsHome.append(credits);
    }
    workspace.hidden = Boolean(panel);
    for (const screen of document.querySelectorAll('.mobile-screen')) {
      screen.classList.toggle('current', screen === panel);
    }
    selectTab(panel ? panel.id : dock.dataset.page);
    if (panel) {
      panel.querySelector('h1').focus({ preventScroll: true });
      window.scrollTo(0, 0);
    }
  }
  mobile.addEventListener('change', syncNavigation);
  window.addEventListener('hashchange', syncNavigation);
  window.addEventListener('pageshow', event => { if (event.persisted) syncNavigation(); });
  syncNavigation();
}

const studentModal = document.getElementById('studentModal');
if (studentModal && studentModal.parentElement !== document.body) {
  document.body.append(studentModal);
}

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
document.querySelectorAll('form[method="post"]:not(.attendance-actions)').forEach(form => {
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
    const last = rows[rows.length - 1].querySelector('select,input:not(.staff-picker-panel input)');
    if (!last.value.trim()) { last.focus(); last.reportValidity(); return; }
    const row = rows[0].cloneNode(true);
    row.querySelector('select,input:not(.staff-picker-panel input)').value = '';
    list.append(row);refresh();row.querySelector('select,input:not(.staff-picker-panel input)').focus();
  });
  list.addEventListener('click', event => {
    const remove = event.target.closest('.remove-row');
    if (!remove) return;
    const row = remove.closest('.repeat-row');
    if (list.children.length === 1) {const field=row.querySelector('select,input:not(.staff-picker-panel input)');field.value='';field.dispatchEvent(new Event('change'));}
    else row.remove();
    refresh();list.querySelector('select,input:not(.staff-picker-panel input)').focus();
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
    const field = label.querySelector('select,input:not(.staff-picker-panel input)') || document.getElementById(label.htmlFor);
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


// Search lives inside each faculty dropdown; the native select remains the submitted field.
function setupStaffPickers(){
 document.querySelectorAll('#staff-incharge-list .repeat-row').forEach(row=>{
  if(row._staffPickerReady)return;row._staffPickerReady=true;
  row.querySelector('.staff-picker')?.remove();
  const select=row.querySelector('select');
  const options=[...select.options].filter(o=>o.value).map(o=>({value:o.value,label:o.text}));
  select.hidden=true;
  const picker=document.createElement('div');picker.className='staff-picker';
  const toggle=document.createElement('button');toggle.type='button';toggle.className='form-select staff-picker-toggle';toggle.setAttribute('aria-expanded','false');
  const panel=document.createElement('div');panel.className='staff-picker-panel';panel.hidden=true;
  const search=document.createElement('input');search.type='search';search.className='form-control';search.placeholder='Search name or staff ID';search.setAttribute('aria-label','Search staff');
  const list=document.createElement('div');list.className='staff-picker-options';
  function sync(){toggle.textContent=options.find(o=>o.value===select.value)?.label||'Select faculty';}
  function close(){panel.hidden=true;toggle.setAttribute('aria-expanded','false');}
  function render(){
   const term=search.value.trim().toLocaleLowerCase();const matches=options.filter(o=>o.label.toLocaleLowerCase().includes(term));list.replaceChildren();
   const clear=document.createElement('button');clear.type='button';clear.className='staff-picker-option';clear.textContent='Select faculty';clear.addEventListener('click',()=>{select.value='';sync();close();toggle.focus();});list.append(clear);
   matches.forEach(o=>{const button=document.createElement('button');button.type='button';button.className='staff-picker-option';button.textContent=o.label;button.setAttribute('aria-pressed',String(o.value===select.value));button.addEventListener('click',()=>{select.value=o.value;select.dispatchEvent(new Event('change',{bubbles:true}));sync();close();toggle.focus();});list.append(button);});
   if(!matches.length){const empty=document.createElement('p');empty.className='caption-2';empty.textContent='No matching staff';list.append(empty);}
  }
  toggle.addEventListener('click',()=>{const open=panel.hidden;panel.hidden=!open;toggle.setAttribute('aria-expanded',String(open));if(open){search.value='';render();search.focus();}});
  search.addEventListener('input',render);picker.addEventListener('keydown',e=>{if(e.key==='Escape'){close();toggle.focus();}});
  document.addEventListener('click',e=>{if(!picker.contains(e.target))close();});select.addEventListener('change',sync);
  panel.append(search,list);picker.append(toggle,panel);select.after(picker);sync();
 });
}
setupStaffPickers();
const staffPickerList=document.getElementById('staff-incharge-list');
if(staffPickerList)new MutationObserver(setupStaffPickers).observe(staffPickerList,{childList:true});

// Mobile details use the displayed table cells, including formatted status and availability notes.
const directoryList = document.querySelector('.directory-mobile');
if (directoryList) {
  const table = directoryList.nextElementSibling.querySelector('table');
  const details = document.getElementById('studentDetails');
  const editAction = details.querySelector('[data-directory-edit]');
  const phone = window.matchMedia('(max-width: 767px)');
  let opener;
  let edit;

  directoryList.addEventListener('click', event => {
    const button = event.target.closest('button[data-row]');
    if (!button || !phone.matches) return;
    const row = table.tBodies[0].rows[Number(button.dataset.row)];
    const fields = details.querySelector('dl');
    fields.replaceChildren();
    Array.from(row.cells).slice(0, -1).forEach((cell, index) => {
      const label = document.createElement('dt');
      label.textContent = table.tHead.rows[0].cells[index].textContent;
      const value = document.createElement('dd');
      value.append(...Array.from(cell.childNodes, node => node.cloneNode(true)));
      fields.append(label, value);
    });
    opener = button;
    edit = row.querySelector('.edit-student:not(:disabled)');
    editAction.hidden = !edit || !window.bootstrap?.Modal;
    details.showModal();
  });

  editAction.addEventListener('click', () => {
    if (!edit) return;
    details.close();
    document.getElementById('studentModal').addEventListener('hidden.bs.modal', () => {
      (phone.matches ? opener : edit).focus();
    }, { once: true });
    edit.click();
  });
  phone.addEventListener('change', () => {
    if (!phone.matches && details.open) {
      details.close();
      edit?.focus();
    }
  });
}

const noticeAudience=document.getElementById('notice-audience');
if(noticeAudience){const updateAudience=()=>{const specific=noticeAudience.value==='Specific';document.getElementById('notice-bus-wrap').hidden=!specific;const bus=document.getElementById('notice-bus');bus.required=specific;bus.disabled=!specific;};noticeAudience.addEventListener('change',updateAudience);updateAudience();}


const attendanceConfirmation=document.querySelector('.attendance-confirmation');
if(attendanceConfirmation){
 const timer=setTimeout(()=>attendanceConfirmation.remove(),5000);
 attendanceConfirmation.querySelector('button').addEventListener('click',()=>{clearTimeout(timer);attendanceConfirmation.remove();});
}


// Save each attendance choice without navigating away from the list.
let pendingAttendanceSaves = 0;
document.querySelectorAll('form.attendance-actions').forEach(form => {
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (form.dataset.submitting || !event.submitter) return;
    const status = event.submitter.value;
    const previous = form.querySelector('[aria-pressed="true"]')?.value;
    const data = new FormData(form);
    data.set('status', status);
    const buttons = [...form.querySelectorAll('button')];
    const submit = document.querySelector('form[action="staff.php?action=submit"] button');
    let feedback = form.parentElement.querySelector('.attendance-save-feedback');
    if (!feedback) {
      feedback = document.createElement('small');
      feedback.className = 'attendance-save-feedback';
      feedback.setAttribute('role', 'status');
      form.after(feedback);
    }
    feedback.textContent = 'Saving…';
    form.dataset.submitting = 'true';
    buttons.forEach(button => { button.disabled = true; });
    pendingAttendanceSaves++;
    if (submit) submit.disabled = true;
    try {
      const response = await fetch(form.action, {
        method: 'POST', body: data,
        headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}
      });
      if (!response.headers.get('content-type')?.includes('application/json')) {
        throw new Error('Session expired or save unavailable. Refresh and try again.');
      }
      const result = await response.json();
      if (!response.ok || result.error) throw new Error(result.error || 'Attendance could not be saved.');
      buttons.forEach(button => button.setAttribute('aria-pressed', String(button.value === result.status)));
      feedback.textContent = '';
      if (previous !== result.status) {
        const changes = {[result.status.toLowerCase()]: 1, [previous ? previous.toLowerCase() : 'pending']: -1};
        document.querySelectorAll('#attendance-summary .attendance-stat').forEach(card => {
          const category = new URL(card.href).searchParams.get('category');
          const count = card.querySelector('strong');
          if (count && changes[category]) count.textContent = String(Math.max(0, Number(count.textContent) + changes[category]));
        });
      }
    } catch (error) {
      feedback.textContent = error.message || 'Save failed. Please try again.';
    } finally {
      delete form.dataset.submitting;
      buttons.forEach(button => { button.disabled = button.getAttribute('aria-pressed') === 'true'; });
      pendingAttendanceSaves--;
      if (submit) submit.disabled = pendingAttendanceSaves > 0;
    }
  });
});

document.querySelector('.bus-directory-table tbody')?.addEventListener('click', event => {
  if (event.target.closest('a, button, summary')) return;
  const disclosure = event.target.closest('tr')?.querySelector('.bus-disclosure');
  if (disclosure && disclosure.getClientRects().length) disclosure.open = !disclosure.open;
});


// Check for ERP updates while the directory is open; do not interrupt edits.
const studentSyncForm=document.getElementById('student-auto-sync');
if(studentSyncForm){
  let syncing=false;
  setInterval(async()=>{
    if(syncing || document.hidden || document.querySelector('.modal.show,dialog[open]') || document.activeElement?.matches('input,select,textarea'))return;
    syncing=true;
    const feedback=document.getElementById('student-sync-feedback');
    try{
      const response=await fetch(studentSyncForm.action,{method:'POST',body:new FormData(studentSyncForm),headers:{Accept:'application/json'}});
      if(!response.ok || !response.headers.get('content-type')?.includes('application/json'))throw new Error();
      const result=await response.json();
      if(result.error)throw new Error();
      feedback.textContent='';
      if(result.fingerprint!==studentSyncForm.dataset.fingerprint && !document.querySelector('.modal.show,dialog[open]') && !document.activeElement?.matches('input,select,textarea'))location.reload();
    }catch(error){feedback.textContent='Automatic sync unavailable. Retrying shortly.';}
    finally{syncing=false;}
  },60000);
}
