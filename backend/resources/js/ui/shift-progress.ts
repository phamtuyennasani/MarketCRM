export type ShiftStatus = 'closed' | 'counting' | 'open' | 'off';
export type ShiftSite = { id: string; label: string; status: ShiftStatus };
export type ShiftDay = { businessDate: string; sites: readonly ShiftSite[] };

// Match the selected business date exactly. Never reuse another day's progress.
export function shiftProgress(days: readonly ShiftDay[], businessDate: string, siteId = 'all') {
    const day = days.find(day => day.businessDate === businessDate);
    const sites = day?.sites.filter(site => siteId === 'all' || site.id === siteId) ?? [];
    const groups = {
        closed: sites.filter(site => site.status === 'closed'),
        counting: sites.filter(site => site.status === 'counting'),
        open: sites.filter(site => site.status === 'open'),
        off: sites.filter(site => site.status === 'off'),
    };
    const active = sites.length - groups.off.length;
    return {
        available: sites.length > 0,
        groups, active,
        remaining: active - groups.closed.length,
        percent: active ? Math.round(groups.closed.length / active * 100) : null,
        widths: {
            closed: active ? groups.closed.length / active * 100 : 0,
            counting: active ? groups.counting.length / active * 100 : 0,
            open: active ? groups.open.length / active * 100 : 0,
        },
    };
}
