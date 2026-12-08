import { financialReport } from './report-financial';
import { revenueReport } from './report-revenue';
import { validateReportFilter, reportQuery, operationalKinds, salesFilterKinds, type ReportActor, type ReportFilter, type ReportKind } from './report-time';
import { reportBounds, emptyReport } from './report-common';
import type { ReportWorld, ReportCapture, ReportResult } from './report-types';
import { activityReport } from './report-handoff-activity';
import { operationalReport } from './report-operations';

export function queryReport(world:ReportWorld,kind:ReportKind,filter:ReportFilter,actor:ReportActor,source?:ReportCapture['source']):ReportResult{
    const {scope}=validateReportFilter(filter,kind,actor,world.observedAt);
    if(source==='handoff-activity')return activityReport(filter,actor,scope);
    if(operationalKinds.includes(kind)){
        if(salesFilterKinds.includes(kind))reportBounds(filter,world.periods);
        return operationalReport(world,kind,filter,actor,scope);
    }
    reportBounds(filter,world.periods);
    if(filter.basis==='original'){
        const saved=world.frozen.find(item=>scope.length===1&&scope[0]===item.site&&['period','periods'].includes(filter.mode)&&filter.firstDay===item.day&&(filter.mode==='period'||filter.lastDay===item.day));
        if(!saved||filter.cutoff<saved.cutoff){
            const out=emptyReport(kind,scope);out.complete=false;out.notes=['Chưa có đủ cơ sở Số gốc đã chốt tại mốc và phạm vi này. Chọn Hiệu lực hoặc Sạp 1 · ca ngày 03/12 sau mốc chốt 06:00 ngày 04/12.'];return out;
        }
        const frozen={...filter,basis:'effective' as const,cutoff:saved.cutoff};
        const frozenWorld={...world,...saved.data};
        const result=kind==='revenue'?revenueReport(frozenWorld,frozen,actor,scope):financialReport(frozenWorld,kind,frozen,actor,scope);
        result.notes.unshift('Số gốc: snapshot ca ngày 03/12, chốt 06:00 ngày 04/12; không dùng điều chỉnh sau mốc chốt.');return result;
    }
    return kind==='revenue'?revenueReport(world,filter,actor,scope):financialReport(world,kind,filter,actor,scope);
}
export function reportFingerprint(kind:ReportKind,filter:ReportFilter,result:ReportResult){return JSON.stringify({kind,filter:reportQuery(filter,kind),result});}
let sequence=0;
export function captureReport(world:ReportWorld,kind:ReportKind,filter:ReportFilter,actor:ReportActor,source?:ReportCapture['source']):ReportCapture{
    const result=queryReport(world,kind,filter,actor,source),safeFilter=structuredClone(filter);
    return {id:'report-'+(++sequence),kind,filter:safeFilter,result:structuredClone(result),owner:actor.id,fingerprint:reportFingerprint(kind,safeFilter,result),createdAt:new Date().toISOString(),source};
}
export function guardReportCapture(capture:ReportCapture,world:ReportWorld,actor:ReportActor){
    if(!actor.export||actor.id!==capture.owner||!capture.result.scope.every(site=>actor.sites.includes(site)))throw new Error('Bạn không còn quyền xuất bản dữ liệu này.');
    const now=queryReport(world,capture.kind,capture.filter,actor,capture.source);
    if(reportFingerprint(capture.kind,capture.filter,now)!==capture.fingerprint)throw new Error('Số liệu đã thay đổi. Làm mới báo cáo trước khi xuất.');
    if(!capture.result.columns.length)throw new Error('Bản báo cáo chưa có cơ sở số liệu để xuất.');
}
