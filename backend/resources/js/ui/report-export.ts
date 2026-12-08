import type { ReportCapture } from './report-types';
export type ReportArtifact={captureId:string;filename:string;mimeType:string;bytes:Uint8Array;sha256:string;rows:number};
function csvCell(raw:string,numeric=false){
    const canonical=numeric&&/^-?\d+(?:\.\d+)?$/.test(raw);
    const safe=!canonical&&/^[\s\u0000-\u001f]*[=+@-]/.test(raw)?"'"+raw:raw;
    return '"'+safe.replaceAll('"','""')+'"';
}
export async function buildReportCsv(capture:ReportCapture):Promise<ReportArtifact>{
    if(capture.result.rows.length>20000)throw new Error('Báo cáo vượt giới hạn 20.000 dòng. Thu hẹp bộ lọc trước khi xuất.');
    const rows=[capture.result.columns.map(v=>csvCell(v)).join(','),...capture.result.rows.map(row=>row.cells.map(cell=>csvCell(cell.raw,cell.numeric)).join(','))];
    const bytes=new TextEncoder().encode('\uFEFF'+rows.join('\r\n')+'\r\n');
    if(bytes.length>5*1024*1024)throw new Error('Tệp vượt giới hạn 5 MiB. Thu hẹp bộ lọc trước khi xuất.');
    const hash=await crypto.subtle.digest('SHA-256',bytes);
    return {captureId:capture.id,filename:`bao_cao_${capture.kind}.csv`,mimeType:'text/csv; charset=utf-8',bytes,sha256:Array.from(new Uint8Array(hash),n=>n.toString(16).padStart(2,'0')).join(''),rows:capture.result.rows.length};
}
