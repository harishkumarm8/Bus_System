'use strict';
function buildAttendancePdf(data, Pdf) {
  const doc = new Pdf({orientation:'landscape', unit:'mm', format:'a4'});
  const rows = data.rows;
  const present = rows.reduce((n,row)=>n+(row.attendance_status==='Present'?1:0)+(data.period==='All' && row.evening_status==='Present'?1:0),0);
  const absent = rows.reduce((n,row)=>n+(row.attendance_status==='Absent'?1:0)+(data.period==='All' && row.evening_status==='Absent'?1:0),0);
  const combined = data.period === 'All';
  const fields = ['student_name','reg_no','year','dept','bus_no','drop_point','attendance_status','staff_user_id','attendance_session'];
  if(combined){fields[5]='attendance_status';fields[6]='evening_status';fields[7]='staff_user_id';fields[8]='evening_staff_user_id';}
  const header = () => {
    doc.setFontSize(16);doc.setTextColor(104,17,114);
    doc.text('GRACE COLLEGE OF ENGINEERING',148.5,15,{align:'center'});
    doc.setFontSize(11);doc.setTextColor(40);
    doc.text('Bus attendance report | ' + data.date + ' | ' + (data.period || 'Morning'),148.5,23,{align:'center'});
    doc.setFontSize(9);
    doc.text('Records: '+rows.length+'   Present: '+present+'   Absent: '+absent,148.5,30,{align:'center'});
  };
  doc.autoTable({
    startY:40, margin:{top:40,bottom:44,left:14,right:14},
    head:[combined?['Student name','Register no.','Year','Department','Bus','Morning','Evening','Morning staff','Evening staff']:['Student name','Register no.','Year','Department','Bus','Drop point','Status','Faculty ID','Session']],
    body:rows.length ? rows.map(row => fields.map(key => String(row[key] ?? (key.includes('status')?'Not yet marked':'Unassigned')))) : [[{content:'No attendance records for the selected filters.',colSpan:9}]],
    styles:{fontSize:8,cellPadding:2.5,overflow:'linebreak'},
    headStyles:{fillColor:[104,17,114],textColor:255},
    alternateRowStyles:{fillColor:[248,243,249]},
    columnStyles:{0:{cellWidth:52},1:{cellWidth:34},2:{cellWidth:14},3:{cellWidth:30},4:{cellWidth:18},5:{cellWidth:42},6:{cellWidth:25},7:{cellWidth:32},8:{cellWidth:22}},
    didDrawPage:header
  });
  const pages=doc.getNumberOfPages();
  for(let page=1;page<=pages;page++) {
    doc.setPage(page);doc.setFontSize(8);doc.setTextColor(100);
    doc.text('Transport details reflect current assignments.',14,202);
    doc.text('Page '+page+' of '+pages,283,202,{align:'right'});
  }
  doc.setPage(pages);doc.setFontSize(10);doc.setTextColor(40);doc.setDrawColor(150);
  ['Bus Incharge','AO','Principal'].forEach((label,index)=>{const x=49+index*99.5;doc.line(x-25,184,x+25,184);doc.text(label,x,191,{align:'center'});});
  return doc;
}
if (typeof document !== 'undefined') document.getElementById('download-report-pdf')?.addEventListener('click', async function () {
  const feedback=document.getElementById('pdf-feedback');
  this.disabled=true;feedback.textContent='Preparing PDF report…';
  try {
    const response=await fetch(this.dataset.url,{credentials:'same-origin',headers:{Accept:'application/json'}});
    if(!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Report unavailable. Sign in again and retry.');
    const data=await response.json();
    if(data.error)throw new Error(data.error);
    const doc=buildAttendancePdf(data,window.jspdf.jsPDF);
    doc.save('attendance-'+data.date+'.pdf');feedback.textContent='PDF report downloaded.';
  } catch(error) { feedback.textContent=error.message || 'PDF download failed. Please retry.'; }
  finally { this.disabled=false; }
});
if (typeof module !== 'undefined') module.exports={buildAttendancePdf};
