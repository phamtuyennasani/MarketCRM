import { moneySum, salesMoney, salesPrice, type Money } from './sales';
import { openingMoment } from './opening-stock';
import { reportInTime, type ReportActor, type ReportFilter, type ReportKind } from './report-time';
import type { ReportCell, ReportKpi, ReportMeta, ReportRecord, ReportResult } from './report-types';
import { reportProducts, reportCustomers, reportPeople, reportSuppliers } from './fixtures/reports';
export const RPT_ZERO='0';
export const rptSum=(values:readonly Money[])=>moneySum(values);
export const rptAdd=(...values:Money[])=>moneySum(values);
export const rptNeg=(value:Money)=>(-BigInt(value)).toString();
export const rptKg=(grams:number|null)=>grams===null?'Chưa xác định':new Intl.NumberFormat('vi-VN',{maximumFractionDigits:3}).format(grams/1000)+' kg';
export const rptMoney=(value:Money|null)=>value===null?'Chưa xác định':salesMoney(value);
export const rptDay=(day:string|null)=>day?'Ca ngày '+day.split('-').reverse().join('/'):'Ngoài ca / Chưa gán ngày ca';
export const rptStamp=(value:string)=>{const date=new Date(value);if(!Number.isFinite(date.getTime()))return 'Ngày giờ không hợp lệ';const parts=new Intl.DateTimeFormat('en-GB',{timeZone:'Asia/Ho_Chi_Minh',day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).formatToParts(date);const part=(type:string)=>parts.find(p=>p.type===type)?.value;return `${part('day')}/${part('month')} ${part('hour')}:${part('minute')}`;};
export const rptProduct=(id:string)=>reportProducts.find(row=>row.id===id)?.label??id;
export const rptCustomer=(id:string)=>reportCustomers.find(row=>row.id===id)?.label??id;
export const rptPerson=(id:string)=>reportPeople.find(row=>row.id===id)?.label??id;
export const rptSupplier=(id:string)=>reportSuppliers.find(row=>row.id===id)?.label??id;
export const textCell=(text:string,extra:Partial<ReportCell>={}):ReportCell=>({text,raw:text,...extra});
function decimal(value:bigint,scale:number){const negative=value<0n;const digits=(negative?-value:value).toString().padStart(scale+1,'0');const fraction=digits.slice(-scale).replace(/0+$/,'');return (negative?'-':'')+digits.slice(0,-scale)+(fraction?'.'+fraction:'');}
export const moneyCell=(value:Money|null,extra:Partial<ReportCell>={}):ReportCell=>({text:rptMoney(value),raw:value===null?'Chưa xác định':decimal(BigInt(value),7),numeric:value!==null,tone:value===null?'warning':BigInt(value)<0n?'red':undefined,...extra});
export const kgCell=(grams:number|null,extra:Partial<ReportCell>={}):ReportCell=>({text:rptKg(grams),raw:grams===null?'Chưa xác định':decimal(BigInt(grams),3),numeric:grams!==null,...extra});
export const numberCell=(value:number,suffix='',extra:Partial<ReportCell>={}):ReportCell=>({text:new Intl.NumberFormat('vi-VN').format(value)+suffix,raw:String(value),numeric:true,...extra});
export const priceCell=(unit:string|null,extra:Partial<ReportCell>={}):ReportCell=>({text:unit===null?'Chưa xác định':salesPrice(unit)+'/kg',raw:unit===null?'Chưa xác định':decimal(BigInt(unit),4),numeric:unit!==null,tone:unit===null?'warning':undefined,...extra});
export const moneyKpi=(label:string,value:Money|null,detail?:string,tone?:ReportCell['tone']):ReportKpi=>({label,text:rptMoney(value),detail,tone:tone??(value===null?'warning':BigInt(value)<0n?'red':undefined)});
export const kgKpi=(label:string,value:number,detail?:string):ReportKpi=>({label,text:rptKg(value),detail});
export const reportScope=(meta:Pick<ReportMeta,'site'>,filter:ReportFilter,actor:ReportActor)=>actor.sites.includes(meta.site)&&(filter.site==='all'||meta.site===filter.site);
export function reportDimensions(meta:ReportMeta,filter:ReportFilter,kind:ReportKind){
    if(['revenue','collections','overview','sales','costs'].includes(kind)&&filter.seller!=='all'&&meta.seller!==filter.seller)return false;
    if(kind==='collections'&&filter.collector!=='all'&&meta.collector!==filter.collector)return false;
    if(!['revenue','collections','debt','refunds','cash','handoffs'].includes(kind))for(const field of ['product','lot','supplier'] as const)if(filter[field]!=='all'&&meta[field]!==filter[field])return false;
    return true;
}
export const reportMetaSelected=(meta:ReportMeta,filter:ReportFilter,actor:ReportActor,kind:ReportKind)=>reportScope(meta,filter,actor)&&reportDimensions(meta,filter,kind)&&reportInTime(meta.at,meta.day,filter);
export function reportBounds(filter:ReportFilter,periods:{day:string;from:string;to:string}[]){
    const cutoff=openingMoment(filter.cutoff);
    if(filter.mode==='all')return {from:-Infinity,end:cutoff};
    if(filter.mode==='range')return {from:openingMoment(filter.from),end:Math.min(cutoff,openingMoment(filter.to)-1)};
    const first=periods.find(p=>p.day===filter.firstDay),last=periods.find(p=>p.day===(filter.mode==='period'?filter.firstDay:filter.lastDay));
    if(!first||!last)throw new Error('Ngày ca chưa có trong bản dữ liệu này.');
    if(Date.parse(first.from)>cutoff)throw new Error('Ngày ca bắt đầu sau Mốc dữ liệu.');
    return {from:Date.parse(first.from),end:Math.min(cutoff,Date.parse(last.to))};
}
export function reportRecord(code:string,title:string,meta:ReportMeta,fields:Record<string,string>,children?:ReportRecord[]):ReportRecord{return{id:code,code,title,site:meta.site,at:meta.at,day:meta.day,fields:Object.entries(fields).map(([label,value])=>({label,value})),children};}
export function emptyReport(kind:ReportKind,scope:string[]):ReportResult{return{kind,scope,columns:[],rows:[],kpis:[],records:[],notes:[],complete:true,missing:0,sourceVersions:[]};}
