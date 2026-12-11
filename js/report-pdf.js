'use strict';
function reportDate(value){return /^\d{4}-\d{2}-\d{2}$/.test(value)?value.split('-').reverse().join('-'):value;}

function buildAttendancePdf(data, Pdf) {
  const doc = new Pdf({orientation:'landscape', unit:'mm', format:'a4'});
  const rows = data.rows;
  const directory = data.kind === 'students';
  const present = rows.reduce((n,row)=>n+(row.attendance_status==='Present'?1:0)+(data.period==='All' && row.evening_status==='Present'?1:0),0);
  const absent = rows.reduce((n,row)=>n+(row.attendance_status==='Absent'?1:0)+(data.period==='All' && row.evening_status==='Absent'?1:0),0);
  const combined = data.period === 'All';
  const fields = ['student_name','reg_no','year','dept','bus_no','drop_point'];
  let reportRows=rows.map(row=>[...fields.map(key=>String(row[key]??'Unassigned')),
    combined?(row.attendance_status||'Not yet marked')+' / '+(row.evening_status||'Not yet marked'):(row.attendance_status||'Not yet marked'),
    combined && row.staff_name!==row.evening_staff_name?(row.staff_name||'Not recorded')+' / '+(row.evening_staff_name||'Not recorded'):(row.staff_name||'Not recorded')]);
  if(directory) reportRows=rows.map(row=>[...fields.map(key=>String(row[key]??'Unassigned')),row.unavailable_reason?'Not available':(row.bus_status||'Inactive')]);
  const header = () => {
    doc.setFontSize(16);doc.setTextColor(104,17,114);
    doc.text('GRACE COLLEGE OF ENGINEERING',148.5,15,{align:'center'});
    doc.setFontSize(11);doc.setTextColor(40);
    doc.text((directory?'Student directory | '+reportDate(data.date):'Bus attendance report | ' + reportDate(data.date) + ' | ' + (data.period || 'Morning')),148.5,23,{align:'center'});
    doc.setFontSize(9);
    doc.text('Records: '+rows.length+(directory?'':'   Present: '+present+'   Absent: '+absent),148.5,30,{align:'center'});
  };
  doc.autoTable({
    startY:40, margin:{top:40,bottom:44,left:14,right:14},
    head:directory?[['Student name','Register no.','Year','Department','Bus','Drop point','Bus status']]:[['Student name','Register no.','Year','Department','Bus','Drop point',combined?'Morning / Evening':(data.period||'Morning'),'Staff name']],
    body:rows.length?reportRows:[[{content:directory?'No matching students.':'No attendance records for the selected filters.',colSpan:directory?7:8}]],
    styles:{fontSize:8,cellPadding:2.5,overflow:'linebreak'},
    headStyles:{fillColor:[104,17,114],textColor:255},
    alternateRowStyles:{fillColor:[248,243,249]},
    columnStyles:directory?{}:{0:{cellWidth:45},1:{cellWidth:31},2:{cellWidth:12},3:{cellWidth:25},4:{cellWidth:12},5:{cellWidth:40},6:{cellWidth:46},7:{cellWidth:58}},
    didDrawPage:header
  });
  const pages=doc.getNumberOfPages();
  for(let page=1;page<=pages;page++) {
    doc.setPage(page);doc.setFontSize(8);doc.setTextColor(100);
    doc.text('Transport details reflect current assignments.',14,202);
    doc.text('Page '+page+' of '+pages,283,202,{align:'right'});
  }
  doc.setPage(pages);doc.setFontSize(10);doc.setTextColor(40);doc.setDrawColor(150);
  ['Staff Incharge','Bus Incharge','AO','Principal'].forEach((label,index)=>{const x=47.625+index*67.25;doc.line(x-24,184,x+24,184);doc.text(label,x,191,{align:'center'});});
  return doc;
}
if (typeof document !== 'undefined') document.getElementById('download-report-pdf')?.addEventListener('click', async function () {
  const feedback=document.getElementById('pdf-feedback');
  this.disabled=true;feedback.textContent='Preparing PDF reportâ€¦';
  try {
    const response=await fetch(this.dataset.url,{credentials:'same-origin',headers:{Accept:'application/json'}});
    if(!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Report unavailable. Sign in again and retry.');
    const data=await response.json();
    if(data.error)throw new Error(data.error);
    const doc=buildAttendancePdf(data,window.jspdf.jsPDF);
    doc.save('attendance-'+reportDate(data.date)+'.pdf');feedback.textContent='PDF report downloaded.';
  } catch(error) { feedback.textContent=error.message || 'PDF download failed. Please retry.'; }
  finally { this.disabled=false; }
});
if (typeof module !== 'undefined') module.exports={buildAttendancePdf};

// Word-compatible .doc export, using the same authorized, filtered report endpoint.
if(typeof document!=='undefined')document.getElementById('download-report-word')?.addEventListener('click',async function(){
 const feedback=document.getElementById('pdf-feedback');this.disabled=true;feedback.textContent='Preparing Word report…';
 try{
  const response=await fetch(this.dataset.url,{credentials:'same-origin',headers:{Accept:'application/json'}});
  if(!response.ok || !response.headers.get('content-type')?.includes('application/json'))throw new Error('Report unavailable. Sign in again and retry.');
  const data=await response.json();if(data.error)throw new Error(data.error);
  const escape=value=>String(value??'Not yet marked').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const all=data.period==='All';
  const fields=all?['student_name','reg_no','dept','year','bus_no','attendance_status','evening_status']:['student_name','reg_no','dept','year','bus_no','attendance_status'];
  const headings=all?['Student name','Register number','Department','Year','Bus','Morning','Evening']:['Student name','Register number','Department','Year','Bus',data.period||'Morning'];
  const html='<!doctype html><html><head><meta charset="utf-8"><title>Attendance report</title><style>@page{size:landscape}body{font-family:Calibri,sans-serif;font-size:11pt}h1{text-align:center;color:#681172;font-size:18pt}h2{text-align:center;font-size:12pt}table{border-collapse:collapse;width:100%}td,th{border:1px solid #ddd;padding:8px}th{background:#681172;color:white}.signatures{margin-top:50px}.signatures td{border:0;text-align:center}</style></head><body><h1>GRACE COLLEGE OF ENGINEERING</h1><h2>Bus attendance report | '+escape(reportDate(data.date))+' | '+escape(data.period||'Morning')+'</h2><table><thead><tr>'+headings.map(h=>'<th>'+escape(h)+'</th>').join('')+'</tr></thead><tbody>'+data.rows.map(row=>'<tr>'+fields.map(key=>'<td>'+escape(row[key])+'</td>').join('')+'</tr>').join('')+'</tbody></table>'+(data.rows.length?'':'<p>No matching attendance records.</p>')+'<table class="signatures"><tr><td>Staff Incharge</td><td>Bus Incharge</td><td>AO</td><td>Principal</td></tr></table></body></html>';
  const url=URL.createObjectURL(new Blob(['\ufeff',html],{type:'application/msword;charset=utf-8'}));const link=document.createElement('a');link.href=url;link.download='attendance-'+reportDate(data.date)+'.doc';document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(url),10000);feedback.textContent='Word report downloaded.';
 }catch(error){feedback.textContent=error.message||'Word download failed.';}finally{this.disabled=false;}
});

if(typeof document!=='undefined')document.querySelectorAll('.download-pdf-bottom').forEach(button=>{
 button.addEventListener('click',()=>{const primary=document.getElementById('download-report-pdf');if(primary && !primary.disabled)primary.click();});
 const primary=document.getElementById('download-report-pdf');
 if(primary)new MutationObserver(()=>{button.disabled=primary.disabled;}).observe(primary,{attributes:true,attributeFilter:['disabled']});
});


if(typeof document!=='undefined') document.getElementById('download-student-directory')?.addEventListener('click',function(){
  const feedback=document.getElementById('student-download-feedback');
  this.disabled=true;
  try{
    const data=JSON.parse(document.getElementById('student-download-data').textContent);
    buildAttendancePdf(data,window.jspdf.jsPDF).save('students-'+reportDate(data.date)+'.pdf');
    feedback.textContent='PDF downloaded.';
  }catch(error){feedback.textContent='PDF download failed. Please refresh and try again.';}
  finally{this.disabled=false;}
});
