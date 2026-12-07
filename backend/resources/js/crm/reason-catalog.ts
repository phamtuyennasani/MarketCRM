export const reasonRecord=(v:unknown):v is Record<string,unknown>=>!!v&&typeof v==='object'&&!Array.isArray(v);
export const reasonKeys=(v:Record<string,unknown>,keys:readonly string[])=>Object.keys(v).length===keys.length&&keys.every(k=>Object.hasOwn(v,k));
export const reasonUuid=(v:unknown):v is string=>typeof v==='string'&&/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(v);
export const reasonVersion=(v:unknown):v is number=>Number.isInteger(v)&&Number(v)>=1&&Number(v)<=4294967295;
export const reasonHash=(v:unknown):v is string=>typeof v==='string'&&/^[0-9a-f]{64}$/.test(v);
export const reasonInstant=(v:unknown):v is string=>typeof v==='string'&&/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/.test(v)&&!Number.isNaN(Date.parse(v))&&new Date(Date.parse(v)).toISOString()===v.slice(0,23)+'Z';
export const reasonType=(v:unknown):v is ReasonType=>v==='WASTE'||v==='ADJUSTMENT';
export type ReasonType='WASTE'|'ADJUSTMENT';
export type ReasonMode='create'|'update';
export type ReasonFields={code:string;name:string;type:ReasonType;is_active:boolean};
export type ReasonEntry=ReasonFields&{id:string;version:number;created_at:string|null;updated_at:string|null};
export type ReasonBody=ReasonFields&{version?:number};
export type ReasonFilters={page:number;reason_id:string|null};
export type ReasonPagination={page:number;last_page:number;total:number;per_page:2};
export type ReasonData={as_of:string;filters:ReasonFilters;capabilities:{manage:boolean};scope:{manage:boolean;site_ids:string[];catalog_site_ids:string[];label:string};reasons:ReasonEntry[];selected_reason:ReasonEntry|null;pagination:ReasonPagination};
export const reasonFieldNames=['code','name','type','is_active']as const;
const text=(v:unknown,max:number):v is string=>typeof v==='string'&&Array.from(v).length<=max;
const ids=(v:unknown):v is string[]=>Array.isArray(v)&&v.every(reasonUuid)&&new Set(v).size===v.length;
export function reasonFields(v:ReasonFields):ReasonFields{return{code:v.code,name:v.name,type:v.type,is_active:v.is_active};}
export function validReasonFields(v:unknown):v is ReasonFields{return reasonRecord(v)&&typeof v.code==='string'&&/^[A-Z0-9][A-Z0-9_-]{0,39}$/.test(v.code)&&text(v.name,200)&&!!v.name&&v.name.trim()===v.name&&reasonType(v.type)&&typeof v.is_active==='boolean';}
export function validReasonEntry(v:unknown):v is ReasonEntry{return reasonRecord(v)&&reasonKeys(v,[...reasonFieldNames,'id','version','created_at','updated_at'])&&reasonUuid(v.id)&&reasonVersion(v.version)&&(v.created_at===null||reasonInstant(v.created_at))&&(v.updated_at===null||reasonInstant(v.updated_at))&&validReasonFields(v);}
export function validReasonBody(v:unknown,mode:ReasonMode):v is ReasonBody{return reasonRecord(v)&&reasonKeys(v,[...reasonFieldNames,...(mode==='update'?['version']:[])])&&(mode==='create'||reasonVersion(v.version))&&validReasonFields(v);}
export function reasonDraft(v:ReasonFields|null=null):ReasonFields{return v?reasonFields(v):{code:'',name:'',type:'WASTE',is_active:true};}
export function reasonBody(v:ReasonFields,version?:number):ReasonBody{return{code:v.code.trim().toUpperCase(),name:v.name.trim(),type:v.type,is_active:v.is_active,...(version===undefined?{}:{version})};}
export function sameReasonBody(a:ReasonBody,b:ReasonBody){return reasonFieldNames.every(k=>a[k]===b[k])&&a.version===b.version&&Object.hasOwn(a,'version')===Object.hasOwn(b,'version');}
export function reasonErrors(v:ReasonFields):Record<string,string>{const errors:Record<string,string>={},body=reasonBody(v);if(!body.code)errors.code='Nhập mã lý do.';else if(!/^[A-Za-z0-9][A-Za-z0-9_-]{0,39}$/.test(v.code.trim()))errors.code='Mã lý do tối đa 40 ký tự; bắt đầu bằng chữ hoặc số, chỉ gồm chữ, số, gạch ngang và gạch dưới.';if(!body.name)errors.name='Nhập tên lý do.';else if(Array.from(body.name).length>200)errors.name='Tên lý do không vượt quá 200 ký tự.';if(!reasonType(v.type))errors.type='Chọn Hao hụt hoặc Điều chỉnh.';return errors;}
export function validReasonFilters(v:unknown):v is ReasonFilters{return reasonRecord(v)&&reasonKeys(v,['page','reason_id'])&&Number.isSafeInteger(v.page)&&Number(v.page)>=1&&Number(v.page)<=1000000&&(v.reason_id===null||reasonUuid(v.reason_id));}
export function validReasonData(v:unknown):v is ReasonData{
 if(!reasonRecord(v)||!reasonKeys(v,['as_of','filters','capabilities','scope','reasons','selected_reason','pagination'])||!reasonInstant(v.as_of)||!validReasonFilters(v.filters)||!reasonRecord(v.capabilities)||typeof v.capabilities.manage!=='boolean'||!reasonRecord(v.scope)||v.scope.manage!==v.capabilities.manage||!ids(v.scope.site_ids)||!ids(v.scope.catalog_site_ids)||!text(v.scope.label,1000)||!Array.isArray(v.reasons)||!v.reasons.every(validReasonEntry)||!reasonRecord(v.pagination))return false;
 const p=v.pagination,siteIds=v.scope.site_ids,catalogIds=v.scope.catalog_site_ids;return catalogIds.every(id=>siteIds.includes(id))&&p.per_page===2&&Number.isSafeInteger(p.total)&&Number(p.total)>=0&&Number.isSafeInteger(p.page)&&Number(p.page)>=1&&p.last_page===Math.max(1,Math.ceil(Number(p.total)/2))&&Number(p.page)<=Number(p.last_page)&&p.page===v.filters.page&&v.reasons.length<=2&&v.reasons.length<=Number(p.total)&&new Set(v.reasons.map(r=>r.id)).size===v.reasons.length&&(v.filters.reason_id===null?v.selected_reason===null:validReasonEntry(v.selected_reason)&&v.selected_reason.id===v.filters.reason_id);
}
export const reasonTypeLabel=(type:ReasonType)=>type==='WASTE'?'Hao hụt (WASTE)':'Điều chỉnh (ADJUSTMENT)';
export function reasonFieldErrors(v:Record<string,unknown>):Record<string,string>{const d=reasonRecord(v.details)?v.details:{},e=reasonRecord(d.errors)?d.errors:reasonRecord(v.errors)?v.errors:{},out:Record<string,string>={};for(const[k,value]of Object.entries(e)){const key=k.replace(/^body\./,'');if(reasonFieldNames.some(f=>f===key)&&!out[key])out[key]=Array.isArray(value)?String(value[0]??''):String(value);}return out;}
