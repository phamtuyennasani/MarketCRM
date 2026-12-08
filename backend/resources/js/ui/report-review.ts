import { ref, shallowRef } from 'vue';
import { reportActor as initialActor, reportFixture } from './fixtures/reports';
import type { ReportCapture } from './report-types';
export const reportWorld=ref(reportFixture());
export const currentReportActor=ref(structuredClone(initialActor));
export const reportCaptures=shallowRef<ReadonlyMap<string,ReportCapture>>(new Map());
export function rememberReport(capture:ReportCapture){const next=new Map(reportCaptures.value);next.set(capture.id,capture);while(next.size>40)next.delete(next.keys().next().value!);reportCaptures.value=next;}
