import jspreadsheet from 'jspreadsheet-ce';
import 'jspreadsheet-ce/dist/jspreadsheet.css';
import 'jsuites/dist/jsuites.css';

function cellText(raw) {
    if (raw == null) {
        return '';
    }
    if (typeof raw === 'object') {
        if (raw.value != null && typeof raw.value !== 'object') {
            return String(raw.value);
        }
        if (typeof raw.display === 'string') {
            return raw.display;
        }

        return '';
    }

    return String(raw);
}

function pasteGrid(data) {
    if (typeof data === 'string') {
        return data.replace(/\r\n|\r/g, '\n').split('\n').map((line) => line.split('\t'));
    }
    if (!Array.isArray(data)) {
        return [];
    }

    return data.map((row) => {
        if (typeof row === 'string') {
            return row.split('\t');
        }
        if (!Array.isArray(row)) {
            return [cellText(row)];
        }

        return row.map(cellText);
    });
}

/** Multi-blok scheiding (kopieerbaar; newline zou bij plakken als rijen uiteenvallen). */
const MULTI_BLOCK_SEP = ' · ';

function splitRosterBlocks(raw) {
    const text = cellText(raw).trim().replace(/\r\n|\r/g, '\n');
    if (text === '') {
        return [];
    }

    if (text.includes('·')) {
        return text.split(/\s*·\s*/).map((part) => part.trim()).filter(Boolean);
    }

    if (text.includes('\n')) {
        const lines = text.split('\n').map((part) => part.trim()).filter(Boolean);
        if (lines.length > 1 && linesAreSeparateBlocks(lines)) {
            return lines;
        }
    }

    return [text];
}

/** duty\\nunit (één stacked cel) vs echte multi-blok-regels. */
function linesAreSeparateBlocks(lines) {
    if (lines.length === 2
        && !lines[0].includes('/')
        && !lines[1].includes('-')
        && /^[A-Za-z0-9]{1,8}$/.test(lines[1])
    ) {
        return false;
    }

    return true;
}

function splitDutyAndUnit(raw) {
    const normalized = raw.replace(/\r\n|\r|\n/g, '/');
    if (normalized.includes('/')) {
        const parts = normalized.split('/').map((part) => part.trim());
        if (parts.length !== 2 || parts[0] === '' || parts[1] === '' || parts[1].includes('/')) {
            return null;
        }

        return [parts[0], parts[1]];
    }

    const timeMatch = raw.match(/^(\d{1,2}:?\d{2}\s*-\s*\d{1,2}:?\d{2})(?:\s+(\S+))?$/);
    if (timeMatch) {
        return [timeMatch[1], timeMatch[2] || null];
    }

    const two = raw.match(/^(\S+)\s+(\S+)$/);
    if (two) {
        return [two[1], two[2]];
    }

    return [raw, null];
}

function formatSingleBlockDisplay(raw) {
    const text = cellText(raw).trim();
    if (text === '') {
        return '';
    }
    const split = splitDutyAndUnit(text);
    if (!split || !split[1]) {
        return text.replace(/\r\n|\r|\n/g, ' ').trim();
    }

    return `${split[0]}\n${split[1].toUpperCase()}`;
}

/** Celwaarde voor de grid: multi = " · "; single = dienst + newline + groep. */
function formatCellDisplay(raw) {
    const blocks = splitRosterBlocks(raw);
    if (blocks.length > 1) {
        return blocks.map((block) => {
            const split = splitDutyAndUnit(block.trim());
            if (!split || !split[1]) {
                return block.trim().replace(/\r\n|\r|\n/g, ' ');
            }

            return `${split[0]}/${split[1].toUpperCase()}`;
        }).join(MULTI_BLOCK_SEP);
    }

    return formatSingleBlockDisplay(blocks[0] ?? raw);
}

/** Terug naar canonical D1/G1 of "blok · blok" voor opslaan/API. */
function canonicalizeCellValue(raw) {
    const blocks = splitRosterBlocks(raw);
    if (blocks.length > 1) {
        return blocks.map((block) => {
            const split = splitDutyAndUnit(block.trim());
            if (!split || !split[1]) {
                return block.trim().replace(/\r\n|\r|\n/g, ' ');
            }

            return `${split[0]}/${split[1].toUpperCase()}`;
        }).join(MULTI_BLOCK_SEP);
    }

    const text = (blocks[0] ?? cellText(raw)).trim();
    if (text === '') {
        return '';
    }
    const split = splitDutyAndUnit(text);
    if (!split || !split[1]) {
        return text.replace(/\r\n|\r|\n/g, ' ').trim();
    }

    return `${split[0]}/${split[1].toUpperCase()}`;
}

function typeAppliesAt(type, locationId) {
    if (type.all_locations !== false || locationId === null || locationId === undefined) {
        return true;
    }

    return (type.location_ids ?? []).includes(locationId);
}

// ShiftTypeLocations::ANYWHERE: daarna telt elke locatie (overal inklokken).
const TYPE_LOCATION_ANYWHERE = 0;

function pickTypeAnywhere(candidates) {
    if (candidates.length === 1) {
        return { type: candidates[0] };
    }
    const global = candidates.find((item) => item.all_locations !== false);

    return global ? { type: global } : { error: 'time.schedule.errors.ambiguous_code' };
}

// Zelfde keuze als ShiftTypeLocations::pick: groep, filter, standaardgroep.
function pickType(candidates, priority) {
    if (candidates.length === 0) {
        return { error: 'time.schedule.errors.unknown_code' };
    }
    if (!Array.isArray(priority)) {
        return pickTypeAnywhere(candidates);
    }
    for (const locationId of priority) {
        if (locationId === TYPE_LOCATION_ANYWHERE) {
            return pickTypeAnywhere(candidates);
        }
        const match = candidates.find((item) => typeAppliesAt(item, locationId));
        if (match) {
            return { type: match };
        }
    }

    return { error: 'time.schedule.errors.code_not_at_location' };
}

function parseDuty(duty, types, priority = null) {
    if (duty.includes('-')) {
        const match = duty.match(/^(\d{1,2}):?(\d{2})\s*-\s*(\d{1,2}):?(\d{2})$/);
        if (!match) {
            return { kind: 'invalid', error: 'time.schedule.errors.invalid_time' };
        }
        const startHour = Number(match[1]);
        const startMinute = Number(match[2]);
        const endHour = Number(match[3]);
        const endMinute = Number(match[4]);
        if (startHour > 23 || endHour > 23 || startMinute > 59 || endMinute > 59) {
            return { kind: 'invalid', error: 'time.schedule.errors.invalid_time' };
        }
        if (endHour * 60 + endMinute <= startHour * 60 + startMinute) {
            return { kind: 'invalid', error: 'time.schedule.errors.night_not_allowed' };
        }

        return { kind: 'free', color: 'none' };
    }

    const code = duty.trim().toUpperCase();
    const picked = pickType(types.filter((item) => item.active && item.code === code), priority);
    const type = picked.type;
    if (!type) {
        return { kind: 'invalid', error: picked.error };
    }

    return {
        kind: type.kind && type.kind !== 'work' ? 'absence' : 'type',
        color: type.color,
        display: type.code,
        absence: Boolean(type.kind && type.kind !== 'work'),
    };
}

function catalogForWorker(worker, units) {
    const all = Array.isArray(units) ? units : [];
    if (!worker || worker.clocks_all_locations) {
        return all;
    }
    const ids = worker.location_ids ?? [];
    if (ids.length === 0) {
        return all;
    }

    return all.filter((unit) => ids.includes(unit.location_id));
}

function unitLocation(unitToken, units) {
    const code = String(unitToken || '').trim().toUpperCase();
    const matches = (Array.isArray(units) ? units : []).filter(
        (unit) => String(unit.code || '').toUpperCase() === code,
    );

    return matches.length === 1 ? matches[0].location_id : null;
}

function parseRosterCellSingle(raw, types, units, priority = null) {
    const trimmed = cellText(raw).trim();
    if (trimmed === '') {
        return { kind: 'empty' };
    }

    const split = splitDutyAndUnit(trimmed);
    if (!split) {
        return { kind: 'invalid', error: 'time.schedule.errors.unknown_code' };
    }

    const [duty, unitToken] = split;
    const groupLocation = unitToken ? unitLocation(unitToken, units) : null;
    const parsed = parseDuty(duty, types, groupLocation !== null ? [groupLocation] : priority);
    if (parsed.kind === 'invalid' || !unitToken) {
        return parsed;
    }

    if (parsed.absence || parsed.kind === 'absence') {
        return { kind: 'invalid', error: 'time.schedule.errors.absence_has_unit' };
    }

    const code = unitToken.trim().toUpperCase();
    if (code === '' || code.length > 8 || !/^[A-Z0-9]+$/.test(code)) {
        return { kind: 'invalid', error: 'time.schedule.errors.unknown_unit' };
    }

    const matches = (Array.isArray(units) ? units : []).filter(
        (unit) => String(unit.code || '').toUpperCase() === code,
    );
    if (matches.length === 0) {
        return { kind: 'invalid', error: 'time.schedule.errors.unknown_unit' };
    }
    if (matches.length > 1) {
        return { kind: 'invalid', error: 'time.schedule.errors.ambiguous_unit', count: matches.length };
    }

    return { ...parsed, unit: code };
}

function parseRosterCell(raw, types, units, priority = null) {
    const blocks = splitRosterBlocks(raw);
    if (blocks.length === 0) {
        return { kind: 'empty' };
    }
    if (blocks.length > 1) {
        const parsed = blocks.map((block) => parseRosterCellSingle(block, types, units, priority));
        const invalid = parsed.find((item) => item.kind === 'invalid');
        if (invalid) {
            return invalid;
        }

        return { kind: 'multi', blocks: parsed };
    }

    return parseRosterCellSingle(blocks[0], types, units, priority);
}

function cellErrorTitle(parsed, payload) {
    const template = payload.error_messages?.[parsed.error] || payload.invalid_message || '';

    return template.replaceAll(':count', String(parsed.count ?? ''));
}

function isWeekendIso(isoDate) {
    const match = String(isoDate).match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!match) {
        return false;
    }
    const weekday = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3])).getDay();

    return weekday === 0 || weekday === 6;
}

/** ISO-weekdag (ma=1 … zo=7) van een Y-m-d datum; null bij ongeldige input. */
function isoWeekdayOfDate(isoDate) {
    const match = String(isoDate).match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!match) {
        return null;
    }
    const weekday = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3])).getDay();

    return weekday === 0 ? 7 : weekday;
}

function weekendColumnIndexes(payload) {
    return new Set(
        (payload.dates ?? []).flatMap((date, index) => (isWeekendIso(date) ? [index + 1] : [])),
    );
}

function localTodayIso() {
    const d = new Date();
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');

    return `${y}-${m}-${day}`;
}

function todayColumnIndexes(payload) {
    const today = localTodayIso();

    return new Set(
        (payload.dates ?? []).flatMap((date, index) => (date === today ? [index + 1] : [])),
    );
}

/** Vergrendelde datums komen server-side uit RosterHistoryLock (app-tijdzone). */
function lockedColumnIndexes(payload) {
    const locked = new Set(payload.locked_dates ?? []);

    return new Set(
        (payload.dates ?? []).flatMap((date, index) => (locked.has(date) ? [index + 1] : [])),
    );
}

/** Is deze gridkolom (1-based datumkolom) een vergrendelde dag in het verleden? */
function isLockedColumn(payload, colIndex) {
    const date = payload?.dates?.[Number(colIndex) - 1];

    return Boolean(date) && (payload.locked_dates ?? []).includes(date);
}

/**
 * Selecteerbaar bereik van datumkolommen: vergrendelde dagen (altijd de
 * vroegste datums) vallen erbuiten. Geeft null als niets selecteerbaar is.
 */
function selectableDayRange(payload, x1, x2) {
    const dayCount = payload?.dates?.length ?? 0;
    let lo = Math.max(1, x1);
    const hi = Math.min(dayCount, x2);
    while (lo <= hi && isLockedColumn(payload, lo)) {
        lo += 1;
    }

    return lo <= hi ? [lo, hi] : null;
}

/** Kolommen die een nieuwe week starten na een gap (vrijdag → maandag zonder weekends). */
function weekStartColumnIndexes(payload) {
    const dates = payload.dates ?? [];
    const cols = new Set();
    for (let i = 1; i < dates.length; i += 1) {
        const prev = Date.parse(`${dates[i - 1]}T12:00:00`);
        const cur = Date.parse(`${dates[i]}T12:00:00`);
        if (!Number.isFinite(prev) || !Number.isFinite(cur)) {
            continue;
        }
        if ((cur - prev) / 86400000 > 1) {
            cols.add(i + 1);
        }
    }

    return cols;
}

function applyWeekendColumns(worksheet, weekendCols) {
    if (Array.isArray(worksheet.headers)) {
        worksheet.headers.forEach((header, colIndex) => {
            header?.classList.toggle('wp-roster-col--weekend', weekendCols.has(colIndex));
        });
    }
    if (Array.isArray(worksheet.cols)) {
        worksheet.cols.forEach((col, colIndex) => {
            col?.colElement?.classList.toggle('wp-roster-col--weekend', weekendCols.has(colIndex));
        });
    }
}

function applyTodayColumns(worksheet, todayCols) {
    if (Array.isArray(worksheet.headers)) {
        worksheet.headers.forEach((header, colIndex) => {
            header?.classList.toggle('wp-roster-col--today', todayCols.has(colIndex));
        });
    }
    if (Array.isArray(worksheet.cols)) {
        worksheet.cols.forEach((col, colIndex) => {
            col?.colElement?.classList.toggle('wp-roster-col--today', todayCols.has(colIndex));
        });
    }
}

function applyWeekStartColumns(worksheet, weekStartCols) {
    if (Array.isArray(worksheet.headers)) {
        worksheet.headers.forEach((header, colIndex) => {
            header?.classList.toggle('wp-roster-col--week-start', weekStartCols.has(colIndex));
        });
    }
    if (Array.isArray(worksheet.cols)) {
        worksheet.cols.forEach((col, colIndex) => {
            col?.colElement?.classList.toggle('wp-roster-col--week-start', weekStartCols.has(colIndex));
        });
    }
}

function applyLockedColumns(worksheet, lockedCols) {
    if (Array.isArray(worksheet.headers)) {
        worksheet.headers.forEach((header, colIndex) => {
            header?.classList.toggle('wp-roster-col--locked', lockedCols.has(colIndex));
        });
    }
    if (Array.isArray(worksheet.cols)) {
        worksheet.cols.forEach((col, colIndex) => {
            col?.colElement?.classList.toggle('wp-roster-col--locked', lockedCols.has(colIndex));
        });
    }
}

/** Kolomindex → feestdag-/vervangingsvlag ({kind, label}) uit payload.day_flags. */
function dayFlagColumnMap(payload) {
    const flags = payload.day_flags ?? {};
    const map = new Map();
    (payload.dates ?? []).forEach((date, index) => {
        const flag = flags[date];
        if (flag && flag.kind) {
            map.set(index + 1, flag);
        }
    });

    return map;
}

function dayFlagTitle(flag, existingTitle) {
    const label = flag?.label || '';
    const base = existingTitle || '';

    if (!label) {
        return base;
    }

    return base ? `${label} — ${base}` : label;
}

function applyDayFlagColumns(worksheet, dayFlags) {
    if (Array.isArray(worksheet.headers)) {
        worksheet.headers.forEach((header, colIndex) => {
            if (!header) {
                return;
            }
            const flag = dayFlags.get(colIndex);
            header.classList.toggle('wp-roster-col--holiday', flag?.kind === 'holiday');
            header.classList.toggle('wp-roster-col--replacement', flag?.kind === 'replacement');
            const title = dayFlagTitle(flag, '');
            if (title) {
                header.title = title;
            } else {
                header.removeAttribute('title');
            }
        });
    }
    if (Array.isArray(worksheet.cols)) {
        worksheet.cols.forEach((col, colIndex) => {
            const flag = dayFlags.get(colIndex);
            col?.colElement?.classList.toggle('wp-roster-col--holiday', flag?.kind === 'holiday');
            col?.colElement?.classList.toggle('wp-roster-col--replacement', flag?.kind === 'replacement');
        });
    }
}

function applyStaffingMarkers(worksheet, payload) {
    const byDate = payload?.staffing_shortfalls;
    if (!Array.isArray(worksheet.headers) || !byDate || typeof byDate !== 'object') {
        return;
    }
    worksheet.headers.forEach((header, colIndex) => {
        if (!header) {
            return;
        }
        const date = payload.dates?.[colIndex - 1];
        const groups = date ? (byDate[date] ?? []) : [];
        const marked = groups.length > 0;
        // Aanvullen kan niet op een vergrendelde dag: geen klik-hint of -doel.
        const fillable = Boolean(payload.staffing_fill_hint) && !isLockedColumn(payload, colIndex);
        header.classList.toggle('wp-roster-col--staffing-shortfall', marked);
        if (marked) {
            header.dataset.wpStaffingTip = JSON.stringify({
                title: payload.staffing_shortfalls_title || '',
                groups,
                hint: fillable ? payload.staffing_fill_hint : '',
            });
            delete header.dataset.wpStaffingDate;
            if (fillable) {
                header.dataset.wpStaffingDate = date;
            }
        } else {
            delete header.dataset.wpStaffingTip;
            delete header.dataset.wpStaffingDate;
        }
    });
}

function rosterTd(cell) {
    if (!cell) {
        return null;
    }
    if (cell.tagName === 'TD') {
        return cell;
    }

    return cell.closest?.('td') ?? cell;
}

function pad2(n) {
    return String(n).padStart(2, '0');
}

function monthBoundsIso(date) {
    const match = String(date).match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!match) {
        return null;
    }
    const year = Number(match[1]);
    const month = Number(match[2]);
    const lastDay = new Date(year, month, 0).getDate();

    return {
        from: `${year}-${pad2(month)}-01`,
        to: `${year}-${pad2(month)}-${pad2(lastDay)}`,
    };
}

function hoursUrlFor(payload, workerId, date, attendance) {
    const base = payload.hours_url;
    if (!base || !workerId || !date) {
        return '';
    }
    try {
        const url = new URL(base, window.location.origin);
        url.searchParams.set('worker', String(workerId));
        // Missing = geen prik die dag → maand tonen i.p.v. lege dagfilter.
        if (attendance === 'missing') {
            const bounds = monthBoundsIso(date);
            url.searchParams.set('from', bounds?.from ?? date);
            url.searchParams.set('to', bounds?.to ?? date);
        } else {
            url.searchParams.set('from', date);
            url.searchParams.set('to', date);
        }

        return `${url.pathname}${url.search}`;
    } catch {
        return '';
    }
}

function workerHoursUrlFor(payload, workerId) {
    const base = payload.hours_url;
    if (!base || !workerId) {
        return '';
    }
    try {
        const url = new URL(base, window.location.origin);
        url.searchParams.set('worker', String(workerId));
        // Zelfde venster als de Aanwezigheid-kaarten: laatste 3 weken.
        const to = new Date();
        const from = new Date();
        from.setDate(from.getDate() - 21);
        url.searchParams.set('from', from.toISOString().slice(0, 10));
        url.searchParams.set('to', to.toISOString().slice(0, 10));

        return `${url.pathname}${url.search}`;
    } catch {
        return '';
    }
}

/**
 * Naamcel (kolom 0, readOnly): heel het vak wordt klikbaar naar het
 * urenoverzicht — geen DOM-injectie, enkel dataset + klasse. De bestaande
 * mousedown-handler (openHoursFromAttendance) dekt ctrl/meta; gewone klik
 * wordt door openWorkerHoursFromName opgepakt.
 */
function applyNameLink(cell, payload, rowDef, worker) {
    const url = rowDef?.type === 'worker' ? workerHoursUrlFor(payload, worker?.id) : '';
    const lines = String(worker?.leave_balance?.title || '').split('\n').filter((line) => line !== '');
    if (lines.length > 0) {
        cell.dataset.wpTipHeading = lines[0];
        cell.dataset.wpTipBody = lines.slice(1).join('\n');
    } else {
        delete cell.dataset.wpTipHeading;
        delete cell.dataset.wpTipBody;
    }
    if (url) {
        cell.dataset.wpHoursUrl = url;
        cell.classList.add('wp-roster-cell--worker-link');
        if (payload.worker_hours_hint) {
            cell.dataset.wpTipAction = payload.worker_hours_hint;
        } else {
            delete cell.dataset.wpTipAction;
        }
    } else {
        delete cell.dataset.wpHoursUrl;
        delete cell.dataset.wpTipAction;
        cell.classList.remove('wp-roster-cell--worker-link');
    }
    const label = [cell.dataset.wpTipHeading, cell.dataset.wpTipBody, cell.dataset.wpTipAction]
        .filter((part) => part)
        .join('\n');
    if (label) {
        cell.setAttribute('aria-label', label);
    } else {
        cell.removeAttribute('aria-label');
    }
    cell.removeAttribute('title');
}

function rosterTipElement() {
    let tip = document.querySelector('[data-wp-roster-tip]');
    if (tip) {
        return tip;
    }
    tip = document.createElement('div');
    tip.className = 'wp-roster-tip';
    tip.dataset.wpRosterTip = '1';
    tip.hidden = true;
    const heading = document.createElement('p');
    heading.className = 'wp-roster-tip__heading';
    const body = document.createElement('p');
    body.className = 'wp-roster-tip__body';
    const action = document.createElement('p');
    action.className = 'wp-roster-tip__action';
    tip.append(heading, body, action);
    document.body.appendChild(tip);

    return tip;
}

function hideRosterTip() {
    const tip = document.querySelector('[data-wp-roster-tip]');
    if (tip) {
        tip.hidden = true;
    }
}

function showRosterTip(cell) {
    const heading = cell.dataset.wpTipHeading || '';
    const body = cell.dataset.wpTipBody || '';
    const action = cell.dataset.wpTipAction || '';
    if (!heading && !body && !action) {
        hideRosterTip();

        return;
    }
    const tip = rosterTipElement();
    tip.querySelector('.wp-roster-tip__heading').textContent = heading;
    tip.querySelector('.wp-roster-tip__body').textContent = body;
    tip.querySelector('.wp-roster-tip__action').textContent = action;
    tip.hidden = false;
    const rect = cell.getBoundingClientRect();
    const tipRect = tip.getBoundingClientRect();
    const left = Math.max(8, Math.min(rect.left, window.innerWidth - tipRect.width - 8));
    let top = rect.top - tipRect.height - 8;
    if (top < 8) {
        top = rect.bottom + 8;
    }
    tip.style.left = `${left}px`;
    tip.style.top = `${top}px`;
}

function attendanceTitle(payload, attendance) {
    const base = payload.attendance_messages?.[attendance] || '';
    const hint = payload.attendance_open_hint || '';
    if (!base) {
        return hint;
    }
    if (!hint || !payload.hours_url) {
        return base;
    }

    return `${base} — ${hint}`;
}

function isAttendanceMarkerClick(td, event) {
    const rect = td.getBoundingClientRect();

    return event.clientX >= rect.right - 18 && event.clientY <= rect.top + 18;
}

function isPendingAbsenceMarkerClick(td, event) {
    const rect = td.getBoundingClientRect();

    return event.clientX <= rect.left + 18 && event.clientY >= rect.bottom - 18;
}

function absenceRequestUrlFor(payload, requestId) {
    const base = payload.absence_requests_url;
    if (!base || !requestId) {
        return '';
    }
    try {
        const url = new URL(base, window.location.origin);
        url.searchParams.set('status', 'pending');
        url.searchParams.set('decide', String(requestId));

        return `${url.pathname}${url.search}`;
    } catch {
        return '';
    }
}

function applyAttendanceLink(cell, url) {
    if (url) {
        cell.dataset.wpHoursUrl = url;
        cell.classList.add('wp-roster-cell--attendance-link');
    } else {
        delete cell.dataset.wpHoursUrl;
        cell.classList.remove('wp-roster-cell--attendance-link');
    }
}

function applyPendingAbsenceLink(cell, url) {
    if (url) {
        cell.dataset.wpAbsenceUrl = url;
        cell.classList.add('wp-roster-cell--pending-absence-link');
    } else {
        delete cell.dataset.wpAbsenceUrl;
        cell.classList.remove('wp-roster-cell--pending-absence-link');
    }
}

function applyCellClasses(worksheet, payload) {
    if (!worksheet || typeof worksheet.getData !== 'function') {
        return;
    }
    const types = payload.types ?? [];
    const weekendCols = weekendColumnIndexes(payload);
    const todayCols = todayColumnIndexes(payload);
    const lockedCols = lockedColumnIndexes(payload);
    const weekStartCols = weekStartColumnIndexes(payload);
    const dayFlags = dayFlagColumnMap(payload);
    applyWeekendColumns(worksheet, weekendCols);
    applyTodayColumns(worksheet, todayCols);
    applyWeekStartColumns(worksheet, weekStartCols);
    applyLockedColumns(worksheet, lockedCols);
    applyDayFlagColumns(worksheet, dayFlags);
    applyStaffingMarkers(worksheet, payload);
    const rowDefs = gridRowDefs(payload);
    const workers = workerById(payload);
    // Unitcatalogus per worker cachen — niet per cel opnieuw filteren.
    const catalogs = new Map();
    const catalogFor = (worker) => {
        const key = worker?.id ?? 0;
        if (!catalogs.has(key)) {
            catalogs.set(key, catalogForWorker(worker, payload.units));
        }

        return catalogs.get(key);
    };
    const rows = worksheet.getData() ?? [];
    rows.forEach((row, rowIndex) => {
        const rowDef = rowDefs[rowIndex];
        const isSection = rowDef?.type === 'section';
        const worker = isSection ? null : workers[rowDef?.worker_id];
        let catalog = null;
        row.forEach((value, colIndex) => {
            const cell = rosterTd(
                typeof worksheet.getCellFromCoords === 'function'
                    ? worksheet.getCellFromCoords(colIndex, rowIndex)
                    : null,
            );
            if (!cell) {
                return;
            }
            if (colIndex === 0) {
                cell.classList.toggle('wp-roster-row--section', isSection);
                applyNameLink(cell, payload, rowDef, worker);

                return;
            }
            if (hoursColumns(payload).length > 0 && colIndex >= payload.dates.length + 1) {
                const hoursIndex = colIndex - payload.dates.length - 1;
                const column = hoursColumns(payload)[hoursIndex];
                if (!column) {
                    return;
                }
                cell.classList.toggle('wp-roster-row--section', isSection);
                cell.classList.add('wp-roster-cell--hours');
                cell.classList.toggle('wp-roster-cell--hours-start', hoursIndex === 0);
                const bag = payload.period === 'month' ? worker?.month_hours : worker?.week_hours;
                const title = bag?.figures?.[hoursIndex]?.title || '';
                if (title) {
                    cell.title = title;
                } else {
                    cell.removeAttribute('title');
                }

                return;
            }
            [...cell.classList].forEach((name) => {
                if (name.startsWith('wp-roster-cell--')) {
                    cell.classList.remove(name);
                }
            });
            cell.classList.toggle('wp-roster-col--weekend', weekendCols.has(colIndex));
            cell.classList.toggle('wp-roster-col--today', todayCols.has(colIndex));
            cell.classList.toggle('wp-roster-col--week-start', weekStartCols.has(colIndex));
            const flag = dayFlags.get(colIndex);
            cell.classList.toggle('wp-roster-col--holiday', flag?.kind === 'holiday');
            cell.classList.toggle('wp-roster-col--replacement', flag?.kind === 'replacement');
            const isLocked = lockedCols.has(colIndex);
            cell.classList.toggle('wp-roster-col--locked', isLocked);
            // Vaste vrije dag: expliciete 0-minuten-rij in het weekpatroon
            // van dít persoon (niet kolombreed — verschilt per worker).
            const date = payload.dates?.[colIndex - 1];
            const isOffDay = Boolean(worker && date && Array.isArray(worker.off_weekdays)
                && worker.off_weekdays.includes(isoWeekdayOfDate(date)));
            cell.classList.toggle('wp-roster-cell--off-day', isOffDay);
            // Geen DOM-injectie in cellen: Jspreadsheet breekt na de eerste edit.
            // Groep onder dienst via newline + CSS (white-space: pre-line).
            const attendanceKey = worker && date ? `${worker.id}:${date}` : '';
            const cellDef = attendanceKey ? payload.cells?.[attendanceKey] : null;
            const valueText = cellText(value).trim();
            const isMultiSummary = Boolean(cellDef?.multi) && valueText === cellDef.display;
            const blockParts = splitRosterBlocks(valueText);
            const split = (isMultiSummary || blockParts.length > 1)
                ? null
                : splitDutyAndUnit(valueText);
            if (split && split[1]) {
                cell.classList.add('wp-roster-cell--stacked');
            }
            if (isSection) {
                cell.classList.add('wp-roster-row--section');
                cell.removeAttribute('aria-invalid');
                cell.removeAttribute('title');
                applyAttendanceLink(cell, '');

                return;
            }
            const attendanceEntry = attendanceKey ? payload.attendance?.[attendanceKey] : null;
            const attendance = typeof attendanceEntry === 'string' ? attendanceEntry : attendanceEntry?.status;
            const marked = Boolean(attendance && attendance !== 'none');
            const hoursUrl = marked ? hoursUrlFor(payload, worker?.id, date, attendance) : '';
            const parsed = isMultiSummary
                ? { kind: 'multi' }
                : parseRosterCell(value, types, (catalog ??= catalogFor(worker)), worker?.type_location_priority ?? null);
            if (parsed.kind === 'multi') {
                cell.classList.add('wp-roster-cell--multi');
            }
            if (parsed.kind === 'invalid') {
                cell.classList.add('wp-roster-cell--invalid');
                cell.title = cellErrorTitle(parsed, payload);
                cell.setAttribute('aria-invalid', 'true');
                applyAttendanceLink(cell, '');
            } else if (parsed.kind === 'multi') {
                cell.removeAttribute('aria-invalid');
                const summary = isMultiSummary
                    ? cellText(cellDef.display).trim()
                    : valueText;
                const multiTitle = `${summary}\n\n`
                    + (marked ? attendanceTitle(payload, attendance) : (payload.multi_hint || ''));
                if (marked) {
                    cell.classList.add(`wp-roster-cell--${attendance}`);
                    cell.title = multiTitle;
                    applyAttendanceLink(cell, hoursUrl);
                } else {
                    cell.title = multiTitle;
                    applyAttendanceLink(cell, '');
                }
            } else if (parsed.color && parsed.color !== 'none') {
                cell.classList.add(`wp-roster-cell--${parsed.color}`);
                cell.removeAttribute('aria-invalid');
                if (marked) {
                    cell.classList.add(`wp-roster-cell--${attendance}`);
                    cell.title = attendanceTitle(payload, attendance);
                    applyAttendanceLink(cell, hoursUrl);
                } else {
                    cell.removeAttribute('title');
                    applyAttendanceLink(cell, '');
                }
            } else {
                cell.removeAttribute('aria-invalid');
                if (marked) {
                    cell.classList.add(`wp-roster-cell--${attendance}`);
                    cell.title = attendanceTitle(payload, attendance);
                    applyAttendanceLink(cell, hoursUrl);
                } else {
                    cell.removeAttribute('title');
                    applyAttendanceLink(cell, '');
                }
            }
            // Notitie-indicator: pennetje in de cel + notitietekst in de tooltip.
            if (cellDef?.has_note) {
                cell.classList.add('wp-roster-cell--note');
                const notes = (cellDef.shifts ?? [])
                    .map((shift) => cellText(shift?.description).trim())
                    .filter(Boolean);
                if (notes.length) {
                    cell.title = `${cell.title ? `${cell.title}\n` : ''}${notes.join('\n')}`;
                }
            }
            // Afwezigheid zonder looncode (vanaf de startdatum van de plicht):
            // amber markering + tooltip "Code ontbreekt".
            if (cellDef?.missing_code) {
                cell.classList.add('wp-roster-cell--missing-code');
                const missingTitle = cellText(payload.missing_code_title || '').trim();
                if (missingTitle) {
                    cell.title = cell.title ? `${cell.title}\n${missingTitle}` : missingTitle;
                }
            }
            // Open verlof/recup: overlay (geen celtekst) — class + tooltip + link.
            const pendingAbsence = attendanceKey ? payload.pending_absences?.[attendanceKey] : null;
            if (pendingAbsence) {
                cell.classList.add('wp-roster-cell--pending-absence');
                const pendingKind = typeof pendingAbsence.kind === 'string' ? pendingAbsence.kind : '';
                if (pendingKind) {
                    cell.classList.add(`wp-roster-cell--pending-absence-${pendingKind}`);
                }
                const pendingTitle = payload.pending_absence_messages?.[pendingKind]
                    || payload.pending_absence_messages?.leave
                    || '';
                const openHint = payload.absence_requests_url
                    ? (payload.pending_absence_open_hint || '')
                    : '';
                const pendingFullTitle = [pendingTitle, openHint].filter(Boolean).join(' — ');
                if (pendingFullTitle) {
                    cell.title = cell.title ? `${cell.title}\n${pendingFullTitle}` : pendingFullTitle;
                }
                applyPendingAbsenceLink(
                    cell,
                    absenceRequestUrlFor(payload, pendingAbsence.request_id),
                );
            } else {
                applyPendingAbsenceLink(cell, '');
            }
            // Goedgekeurde afwezigheid: ballon met de diensten die toen verdwenen.
            const absenceKinds = ['leave', 'recup', 'sick', 'other'];
            const cellKind = typeof cellDef?.kind === 'string' ? cellDef.kind : '';
            const origins = attendanceKey ? payload.replaced_absence_origins?.[attendanceKey] : null;
            if (absenceKinds.includes(cellKind) && Array.isArray(origins) && origins.length > 0) {
                const heading = cellText(payload.replaced_absence_origin_heading || '').trim();
                const duties = origins.map((line) => cellText(line).trim()).filter(Boolean);
                const originLine = duties.length === 0
                    ? ''
                    : (heading ? `${heading} ${duties.join(' · ')}` : duties.join(' · '));
                if (originLine) {
                    cell.title = cell.title ? `${cell.title}\n${originLine}` : originLine;
                }
            }
            // Vaste vrije dag: cel blijft bewerkbaar; tooltip markeert haar.
            if (isOffDay && payload.off_day_label) {
                cell.title = cell.title ? `${cell.title}\n${payload.off_day_label}` : payload.off_day_label;
            }
        });
    });
}

/** Markeert geflagde cellen (worker_id + date) als ongeldig na een geweigerde save. */
function markFlaggedCells(worksheet, payload, cells) {
    if (!worksheet || !Array.isArray(cells) || cells.length === 0) {
        return;
    }
    const rowDefs = gridRowDefs(payload);
    cells.forEach((flag) => {
        const date = cellText(flag?.date).trim();
        const workerId = Number(flag?.worker_id ?? 0);
        const colIndex = (payload.dates ?? []).indexOf(date) + 1;
        const rowIndex = rowDefs.findIndex(
            (row) => row.type !== 'section' && Number(row.worker_id) === workerId,
        );
        if (colIndex < 1 || rowIndex < 0) {
            return;
        }
        const cell = rosterTd(
            typeof worksheet.getCellFromCoords === 'function'
                ? worksheet.getCellFromCoords(colIndex, rowIndex)
                : null,
        );
        if (!cell) {
            return;
        }
        cell.classList.add('wp-roster-cell--invalid');
        cell.setAttribute('aria-invalid', 'true');
    });
}

function workerById(payload) {
    const map = {};
    (payload.workers ?? []).forEach((worker) => {
        map[worker.id] = worker;
    });

    return map;
}

function gridRowDefs(payload) {
    if (Array.isArray(payload.rows) && payload.rows.length > 0) {
        return payload.rows;
    }

    return (payload.workers ?? []).map((worker) => ({
        type: 'worker',
        worker_id: worker.id,
    }));
}

function collectCells(worksheet, payload) {
    const cells = [];
    const byId = workerById(payload);
    const lockedDates = new Set(payload.locked_dates ?? []);
    gridRowDefs(payload).forEach((row, rowIndex) => {
        if (row.type !== 'worker') {
            return;
        }
        const worker = byId[row.worker_id];
        if (!worker) {
            return;
        }
        payload.dates.forEach((date, dayIndex) => {
            const key = `${worker.id}:${date}`;
            const cellDef = payload.cells?.[key];
            // Vergrendelde dag kan via de UI onmogelijk gewijzigd zijn: keep
            // zonder round-trip, zodat bv. pauzes of notities de save niet ten
            // onrechte laten falen (kopiëren/plakken naar deels vergrendelde
            // periodes blijft zo werken).
            if (lockedDates.has(date)) {
                cells.push({ worker_id: worker.id, date, raw: '', keep: true });

                return;
            }
            const raw = worksheet.getValueFromCoords(dayIndex + 1, rowIndex);
            const value = canonicalizeCellValue(raw);
            if (cellDef?.multi && cellText(raw).trim() === cellDef.display) {
                // Ongewijzigde multi-blok-samenvatting: dag behouden, niet parsen.
                cells.push({ worker_id: worker.id, date, raw: '', keep: true });

                return;
            }
            cells.push({ worker_id: worker.id, date, raw: value });
        });
    });

    return cells;
}

function hasInvalidCells(worksheet, payload) {
    const byId = workerById(payload);
    const catalogs = new Map();

    return collectCells(worksheet, payload).some((cell) => {
        if (cell.keep) {
            return false;
        }
        const worker = byId[cell.worker_id];
        const key = worker?.id ?? 0;
        if (!catalogs.has(key)) {
            catalogs.set(key, catalogForWorker(worker, payload.units));
        }

        return parseRosterCell(cell.raw, payload.types ?? [], catalogs.get(key), worker?.type_location_priority ?? null).kind === 'invalid';
    });
}

function hoursColumns(payload) {
    return Array.isArray(payload.hours_columns) ? payload.hours_columns : [];
}

function appendHourCells(line, payload, byId, workerId) {
    const columns = hoursColumns(payload);
    if (columns.length === 0) {
        return;
    }
    const worker = workerId ? byId[workerId] : null;
    const bag = payload.period === 'month' ? worker?.month_hours : worker?.week_hours;
    const figures = bag?.figures ?? [];
    columns.forEach((_, index) => {
        line.push(figures[index]?.value ?? '');
    });
}

function markHoursHeaders(worksheet, payload) {
    if (!worksheet || !Array.isArray(worksheet.headers)) {
        return;
    }
    const start = payload.dates.length + 1;
    const columns = hoursColumns(payload);
    // Maandweergave: de verticale stat-titels staan in de nested (maand-)rij en
    // spannen met rowSpan=2 óók de dagtitel-rij — die blijft daardoor kort.
    const nestedCells = payload.period === 'month'
        ? [...(worksheet.table?.querySelectorAll('thead tr.jss_nested td[data-column]') ?? [])]
        : [];
    const nestedCellFor = (colIndex) => nestedCells.find(
        (td) => String(td.getAttribute('data-column') ?? '').split(',').includes(String(colIndex)),
    );

    worksheet.headers.forEach((cell, index) => {
        if (!cell) {
            return;
        }
        const column = index >= start ? columns[index - start] : null;
        const isHours = Boolean(column);
        // Zichtbare kopcel: bij maand de nested-cel (rowspan), anders de titelrij.
        let head = cell;
        if (isHours && nestedCells.length > 0) {
            const nested = nestedCellFor(index);
            if (nested) {
                nested.rowSpan = 2;
                cell.style.display = 'none';
                head = nested;
            }
        }
        head.classList.toggle('wp-roster-hours-head', isHours);
        head.classList.toggle('wp-roster-hours-head-start', isHours && index === start);

        const existing = head.querySelector(':scope > .wp-roster-hours-label');
        if (!isHours) {
            if (existing) {
                const plain = existing.textContent;
                existing.remove();
                head.textContent = plain;
            }

            return;
        }

        // Draaiing komt uitsluitend uit `.wp-roster-hours-label` (components.css:
        // writing-mode + rotate(180deg)). Geen inline transform: een inline
        // rotate(-90deg) bovenop writing-mode: vertical-rl draait de tekst
        // terug naar horizontaal.
        const label = existing ?? document.createElement('span');
        label.className = 'wp-roster-hours-label';
        label.textContent = column.title || '';
        if (!existing) {
            head.textContent = '';
            head.appendChild(label);
        }

        const hint = column.hint || column.title || '';
        if (hint) {
            head.title = hint;
        }
    });
}

function buildData(payload) {
    const byId = workerById(payload);

    return gridRowDefs(payload).map((row) => {
        if (row.type === 'section') {
            const section = [row.label || '', ...payload.dates.map(() => '')];
            appendHourCells(section, payload, byId, null);

            return section;
        }
        const worker = byId[row.worker_id];
        const line = [worker?.name ?? ''];
        payload.dates.forEach((date) => {
            const key = `${row.worker_id}:${date}`;
            const cell = payload.cells?.[key];
            // Multi-blok-dag: samenvatting verbatim (geen dienst/groep-split).
            line.push(cell?.multi ? (cell.display ?? '') : formatCellDisplay(cell?.display ?? ''));
        });
        appendHourCells(line, payload, byId, row.worker_id);

        return line;
    });
}

function rowTitleOptions(payload) {
    const rows = {};
    let personNo = 0;
    gridRowDefs(payload).forEach((row, rowIndex) => {
        if (row.type === 'section') {
            rows[rowIndex] = { title: '\u00a0' };
        } else {
            personNo += 1;
            rows[rowIndex] = { title: String(personNo) };
        }
    });

    return rows;
}

function applySectionRowStyles(worksheet, payload, { lockSections = false } = {}) {
    const dayCount = payload.dates?.length ?? 0;
    const lastCol = dayCount + hoursColumns(payload).length;
    let personNo = 0;
    gridRowDefs(payload).forEach((row, rowIndex) => {
        const isSection = row.type === 'section';
        const tr = worksheet.rows?.[rowIndex]?.element
            ?? rosterTd(typeof worksheet.getCellFromCoords === 'function'
                ? worksheet.getCellFromCoords(0, rowIndex)
                : null)?.closest('tr')
            ?? null;
        if (tr) {
            tr.classList.toggle('wp-roster-row--section', isSection);
            const indexTd = tr.children[0];
            if (indexTd) {
                indexTd.classList.toggle('wp-roster-row--section', isSection);
                if (isSection) {
                    if (indexTd.textContent !== '\u00a0') {
                        indexTd.textContent = '\u00a0';
                    }
                } else {
                    personNo += 1;
                    const label = String(personNo);
                    if (indexTd.textContent !== label) {
                        indexTd.textContent = label;
                    }
                    indexTd.classList.remove('wp-roster-row--section');
                }
            }
        }
        for (let colIndex = 0; colIndex <= lastCol; colIndex += 1) {
            const cell = typeof worksheet.getCellFromCoords === 'function'
                ? rosterTd(worksheet.getCellFromCoords(colIndex, rowIndex))
                : null;
            if (!cell) {
                continue;
            }
            cell.classList.toggle('wp-roster-row--section', isSection);
            // jspreadsheet-ce 5: setReadOnly(cel-element | 'A1', boolean) — geen
            // (x, y, boolean). Een getal gooit een TypeError die mount() afbreekt
            // vóór markHoursHeaders/fitMonthColumns (alleen met sectierijen).
            if (lockSections && isSection && typeof worksheet.setReadOnly === 'function') {
                worksheet.setReadOnly(cell, true);
            }
        }
    });
}

export function bind(root, wire) {
    if (root.dataset.wpRosterBound === '1') {
        return;
    }
    root.dataset.wpRosterBound = '1';

    const grid = root.querySelector('[data-wp-roster-grid]');
    const banner = root.querySelector('[data-wp-roster-banner]');
    const payloadHost = root.querySelector('[data-wp-roster-payload]');
    if (!grid) {
        return;
    }

    let worksheet = null;
    let payload = null;
    let dirty = false;
    let pendingLeave = null;
    let allowRosterNav = false;
    let lastDaySelection = null;
    let lastDayCell = null;

    const hasUnpublishedShifts = () => {
        if (!payload || !payload.cells) {
            return false;
        }

        const locked = new Set(payload.locked_dates ?? []);

        return Object.entries(payload.cells).some(([key, cell]) => {
            const date = String(key).split(':')[1] ?? '';
            if (date !== '' && locked.has(date)) {
                return false;
            }

            if (Array.isArray(cell?.shifts)) {
                return cell.shifts.some((shift) => shift && shift.status === 'draft');
            }

            return cell && cell.status === 'draft';
        });
    };

    const updateStatusPill = () => {
        // Livewire morft de toolbar — de pill kan vervangen zijn, dus
        // elke update opnieuw opzoeken in plaats van een referentie cachen.
        const pill = root.querySelector('.wp-roster-dirty-pill');
        if (!pill) {
            return;
        }

        if (dirty) {
            pill.textContent = pill.dataset.labelDirty || '';
            pill.hidden = false;
        } else if (hasUnpublishedShifts()) {
            pill.textContent = pill.dataset.labelUnpublished || '';
            pill.hidden = false;
        } else {
            pill.hidden = true;
        }
    };

    const setDirty = (value) => {
        dirty = Boolean(value);
        if (dirty) {
            root.dataset.wpRosterDirty = '1';
        } else {
            delete root.dataset.wpRosterDirty;
        }
        updateStatusPill();
    };

    const runPendingLeave = () => {
        const next = pendingLeave;
        pendingLeave = null;
        setDirty(false);
        if (typeof next === 'function') {
            next();
        }
    };

    const requestLeave = (next) => {
        if (!dirty) {
            next();
            return;
        }
        pendingLeave = next;
        if (typeof wire.openUnsavedLeaveModal === 'function') {
            wire.openUnsavedLeaveModal();
        }
    };

    const showError = (message) => {
        if (!banner) {
            return;
        }
        banner.hidden = !message;
        banner.textContent = message || '';
    };

    const openHoursFromAttendance = (event) => {
        if (event.button !== 0) {
            return;
        }
        const td = event.target?.closest?.('td');
        const url = td?.dataset?.wpHoursUrl;
        if (!url) {
            return;
        }
        if (!event.ctrlKey && !event.metaKey && !isAttendanceMarkerClick(td, event)) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        requestLeave(() => window.location.assign(url));
    };
    // Open verlof/recup: markering linksonder (of Ctrl/Meta zonder uren-link).
    const openAbsenceFromPending = (event) => {
        if (event.button !== 0) {
            return;
        }
        const td = event.target?.closest?.('td');
        const url = td?.dataset?.wpAbsenceUrl;
        if (!url) {
            return;
        }
        const corner = isPendingAbsenceMarkerClick(td, event);
        if (corner) {
            event.preventDefault();
            event.stopPropagation();
            requestLeave(() => window.location.assign(url));

            return;
        }
        if ((event.ctrlKey || event.metaKey) && !td.dataset.wpHoursUrl) {
            event.preventDefault();
            event.stopPropagation();
            requestLeave(() => window.location.assign(url));
        }
    };
    // Dagselectie zelf bijhouden: jspreadsheet reset selectedCell bij mousedown
    // buiten het grid (o.a. de "Dag bewerken"-knop) en zijn eigen highlight is
    // hier niet zichtbaar. Cel-coördinaten komen uit data-x/data-y.
    const selectDayCell = (td) => {
        lastDaySelection = [Number(td.dataset.x), Number(td.dataset.y)];
        if (lastDayCell && lastDayCell !== td) {
            lastDayCell.classList.remove('wp-roster-cell--day-selected');
        }
        td.classList.add('wp-roster-cell--day-selected');
        lastDayCell = td;
    };
    const clearDaySelection = () => {
        lastDayCell?.classList.remove('wp-roster-cell--day-selected');
        lastDayCell = null;
        lastDaySelection = null;
        worksheet?.resetSelection?.();
    };
    const trackDaySelection = (event) => {
        if (event.button !== 0) {
            return;
        }
        const td = event.target?.closest?.('td');
        if (!td || td.dataset.x == null || td.dataset.y == null) {
            return;
        }
        if (isLockedColumn(payload, td.dataset.x)) {
            // Dag in het verleden: geen kader, en "Dag bewerken" in de
            // toolbar mag niet stilletjes de vorige selectie openen.
            clearDaySelection();

            return;
        }
        selectDayCell(td);
    };
    // Naamcel (kolom 0): gewone klik opent het urenoverzicht via de
    // unsaved-changes guard. Ctrl/meta wordt door openHoursFromAttendance
    // afgehandeld (zelfde pad als de attendance-markeringen).
    const openWorkerHoursFromName = (event) => {
        const td = event.target?.closest?.('td.wp-roster-cell--worker-link');
        if (!td || event.button !== 0 || event.ctrlKey || event.metaKey) {
            return;
        }
        const url = td.dataset.wpHoursUrl;
        if (!url) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        requestLeave(() => window.location.assign(url));
    };
    grid.addEventListener('click', openWorkerHoursFromName, true);
    grid.addEventListener('mouseover', (event) => {
        const td = event.target?.closest?.('td');
        if (!td || (!td.dataset.wpTipHeading && !td.dataset.wpTipBody && !td.dataset.wpTipAction)) {
            hideRosterTip();

            return;
        }
        showRosterTip(td);
    });
    grid.addEventListener('mouseleave', hideRosterTip);
    document.addEventListener('scroll', hideRosterTip, true);
    grid.addEventListener('mousedown', trackDaySelection, true);
    grid.addEventListener('mousedown', openAbsenceFromPending, true);
    grid.addEventListener('mousedown', openHoursFromAttendance, true);

    // Rechtsklik-menu op een dagcel: "Dag bewerken" (+ "Uren openen" als de cel
    // een attendance-link heeft). De "Dag bewerken"-knop delegeert naar de
    // bestaande root click-handler via data-wp-roster-day.
    const menu = root.querySelector('[data-wp-roster-menu]');
    const menuHours = menu?.querySelector('[data-wp-roster-menu-hours]');
    const menuDay = menu?.querySelector('[data-wp-roster-day]');
    // Het label staat als data-label-edit in de Blade. Niet zelf in dataset
    // zetten: een Livewire-morph wist attributen die niet in de server-HTML
    // staan, en dan werd de knop leeg (lege witte pop-up).
    const editDayLabel = menuDay?.dataset.labelEdit || menuDay?.textContent.trim() || '';
    // Cel waarop het menu geopend werd (ook een vergrendelde dag, die geen
    // selectiekader krijgt).
    let menuTarget = null;
    const closeMenu = () => {
        if (menu) {
            menu.hidden = true;
        }
        menuTarget = null;
    };
    const openGridMenu = (event) => {
        const td = event.target?.closest?.('td');
        if (!td) {
            return;
        }
        event.preventDefault();
        const colIndex = Number(td.dataset.x);
        const rowIndex = Number(td.dataset.y);
        const rowDef = payload && td.dataset.x != null && td.dataset.y != null
            ? gridRowDefs(payload)[rowIndex]
            : null;
        if (!menu || !rowDef || rowDef.type !== 'worker' || !payload.dates?.[colIndex - 1]) {
            closeMenu();
            return;
        }
        const locked = isLockedColumn(payload, colIndex);
        const hoursUrl = td.dataset.wpHoursUrl ?? '';
        // Verleden: enkel "Corrigeren" voor wie dat mag, en "Uren openen".
        const showDay = !locked || Boolean(payload.can_correct);
        if (!showDay && hoursUrl === '') {
            closeMenu();
            clearDaySelection();
            return;
        }
        if (locked) {
            clearDaySelection();
        } else {
            selectDayCell(td);
        }
        menuTarget = [colIndex, rowIndex];
        if (menuDay) {
            menuDay.hidden = !showDay;
            const editLabel = menuDay.dataset.labelEdit || editDayLabel;
            menuDay.textContent = locked
                ? (payload.correct_label || editLabel)
                : editLabel;
        }
        if (menuHours) {
            menuHours.hidden = hoursUrl === '';
            menuHours.dataset.hoursUrl = hoursUrl;
        }
        menu.hidden = false;
        menu.style.left = `${Math.min(event.clientX, Math.max(0, window.innerWidth - 200))}px`;
        menu.style.top = `${Math.min(event.clientY, Math.max(0, window.innerHeight - 140))}px`;
    };
    grid.addEventListener('contextmenu', openGridMenu);
    document.addEventListener('click', (event) => {
        if (menu && !menu.hidden && !menu.contains(event.target)) {
            closeMenu();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeMenu();
        }
    });

    const destroy = () => {
        if (worksheet) {
            try {
                jspreadsheet.destroy(grid, true);
            } catch {
                // Een half afgebroken blad mag de nieuwe opbouw niet tegenhouden.
            }
            worksheet = null;
        }
        grid.querySelectorAll('.jss').forEach((node) => node.remove());
    };

    // Eerste paint leest de payload uit de HTML. Na een wijziging (ook herstel)
    // vragen we de server: het maand-attribuut is te groot om betrouwbaar te
    // morphen, en de tabel bleef dan op de oude stand staan.
    const readEmbeddedPayload = () => {
        try {
            const raw = payloadHost?.dataset?.wpRosterPayload;
            return raw ? JSON.parse(raw) : null;
        } catch {
            return null;
        }
    };

    let mountGeneration = 0;

    const mount = async (fromServer = false, serverPayload = null) => {
        const generation = ++mountGeneration;
        // De server stuurt de nieuwe payload mee in roster-week-changed. Een
        // aparte wire.payload()-call wachtte achter de lopende update en de
        // grid bleef dan op de oude filter staan tot je herlaadde.
        const nextPayload = serverPayload
            ?? (fromServer
                ? await wire.payload()
                : (readEmbeddedPayload() ?? await wire.payload()));
        if (generation !== mountGeneration || !nextPayload) {
            return;
        }
        destroy();
        payload = nextPayload;
        updateStatusPill();
        lastDaySelection = null;
        lastDayCell = null;
        closeMenu();
        const isMonth = payload.period === 'month';
        const dayCount = payload.dates.length;
        const hourColumns = hoursColumns(payload);
        const lockedDates = new Set(payload.locked_dates ?? []);
        grid.classList.toggle('wp-roster-sheet--month', isMonth);
        grid.classList.toggle('wp-roster-sheet--hours', hourColumns.length > 0);
        const columns = [
            {
                type: 'text',
                title: payload.name_column || 'Name',
                width: isMonth ? 168 : 180,
                readOnly: true,
                align: 'left',
            },
            ...payload.dates.map((date, index) => ({
                type: 'text',
                title: isMonth
                    ? `${payload.day_numbers[index]}\n${payload.day_labels[index]}`
                    : payload.day_labels[index],
                width: isMonth ? 40 : 110,
                readOnly: lockedDates.has(date),
            })),
        ];
        hourColumns.forEach((column) => {
            columns.push({
                type: 'text',
                title: column.title || '',
                width: column.width || 44,
                readOnly: true,
                align: 'center',
            });
        });

        const rowDefs = gridRowDefs(payload);
        const rowCount = Math.max(rowDefs.length, 1);
        // Hoogte = inhoud: geen vast kader met interne verticale scroll.
        const rowPx = isMonth ? 34 : 38;
        // Week: verticale urentitels staan in de enige koprij (5rem).
        // Maand: stat-titels spannen beide koprijen (rowspan) — dagrij blijft kort.
        const titleRowPx = isMonth ? 36 : (hourColumns.length > 0 ? 80 : 36);
        const nestedPx = isMonth && payload.month_label ? 28 : 0;
        const headerPx = nestedPx + titleRowPx;
        // Multi-blok-rijen groeien: elke blok krijgt een eigen regel in de cel.
        const extraRowPx = rowDefs.reduce((extra, row) => {
            if (row.type === 'section' || !row.worker_id) {
                return extra;
            }
            const maxBlocks = Math.max(1, ...payload.dates.map(
                (d) => payload.cells?.[`${row.worker_id}:${d}`]?.shifts?.length ?? 1,
            ));

            return extra + Math.min(Math.max(maxBlocks - 1, 0), 2) * (isMonth ? 10 : 14);
        }, 0);
        const tableHeight = `${headerPx + (rowCount * rowPx) + extraRowPx + 12}px`;
        const worksheetConfig = {
            data: buildData(payload),
            columns,
            rows: rowTitleOptions(payload),
            freezeColumns: 1,
            tableOverflow: true,
            tableWidth: '100%',
            tableHeight,
            allowInsertRow: false,
            allowManualInsertRow: false,
            allowInsertColumn: false,
            allowManualInsertColumn: false,
            allowDeleteRow: false,
            allowDeleteColumn: false,
            columnDrag: false,
            rowDrag: false,
            parseFormulas: false,
            minDimensions: [columns.length, rowCount],
        };
        if (isMonth && payload.month_label) {
            const nested = [
                { title: '', colspan: 1 },
                { title: payload.month_label, colspan: dayCount },
            ];
            // Per uurkolom een eigen cel: die krijgen rowSpan=2 zodat de
            // verticale stat-titels beide koprijen beslaan (zie markHoursHeaders).
            hourColumns.forEach(() => nested.push({ title: '', colspan: 1 }));
            worksheetConfig.nestedHeaders = [nested];
        }

        const paint = (instance, { lockSections = false } = {}) => {
            applyCellClasses(instance, payload);
            applySectionRowStyles(instance, payload, { lockSections });
            markHoursHeaders(instance, payload);
        };

        const instances = jspreadsheet(grid, {
            worksheets: [worksheetConfig],
            contextMenu: () => false,
            onbeforeselection: (_el, x1, y1, x2, y2) => {
                // Enkel echte datumcellen zijn selecteerbaar: naamkolom (0)
                // en de statistiekkolommen (> dayCount) niet. Selecties die
                // er deels overheen lopen klemmen naar de datumkolommen.
                // Vergrendelde dagen (verleden) vallen er ook buiten: geen
                // kader, niet mee in slepen, shift-klik of pijltjes.
                const range = selectableDayRange(payload, x1, x2);
                if (!range) {
                    return false;
                }
                const [cx1, cx2] = range;
                if (cx1 !== x1 || cx2 !== x2) {
                    requestAnimationFrame(() => {
                        worksheet?.updateSelectionFromCoords(cx1, y1, cx2, y2);
                    });

                    return false;
                }
            },
            onbeforechange: (_instance, _cell, x, y, value) => {
                const rowDef = gridRowDefs(payload)[Number(y)];
                // false-waardes worden door jspreadsheet letterlijk als "false"
                // gezet — de bestaande celwaarde teruggeven is de echte no-op.
                const current = () => cellText(
                    worksheet?.getValueFromCoords?.(Number(x), Number(y)) ?? '',
                );
                if (rowDef?.type === 'section' || Number(x) === 0 || Number(x) > payload.dates.length) {
                    return current();
                }
                const date = payload.dates?.[Number(x) - 1];
                if (date && lockedDates.has(date)) {
                    return current();
                }
                const cellDef = rowDef?.worker_id && date
                    ? payload.cells?.[`${rowDef.worker_id}:${date}`]
                    : null;
                value = cellText(value);
                if (cellDef?.multi && current().trim() === cellDef.display) {
                    // Overschrijven met één blok = hele dag vervangen — bevestigen.
                    // Plakken van een multi-samenvatting mag zonder die waarschuwing.
                    const incomingMulti = splitRosterBlocks(value).length > 1;
                    if (!incomingMulti && !window.confirm(payload.multi_replace_confirm || '')) {
                        return current();
                    }
                }
                if (value.trim().startsWith('=')) {
                    return current();
                }
                if (splitRosterBlocks(value).length === 1 && !value.includes('-')) {
                    value = value.trim().toUpperCase();
                }

                return formatCellDisplay(value);
            },
            onbeforepaste: (_instance, data) => pasteGrid(data)
                .map((line) => line.slice(0, dayCount).map((value) => formatCellDisplay(value))),
            onafterchanges: (instance) => {
                paint(instance);
                setDirty(true);
            },
        });

        worksheet = Array.isArray(instances) ? instances[0] : instances;
        paint(worksheet, { lockSections: true });
        shrinkRowHeader(grid);
        requestAnimationFrame(() => {
            if (worksheet && isMonth) {
                fitMonthColumns(worksheet, grid, dayCount);
            }
            if (worksheet) {
                paint(worksheet);
            }
            shrinkRowHeader(grid);
        });
    };

    const shrinkRowHeader = (host) => {
        host.querySelectorAll('.jss_worksheet col:first-child').forEach((col) => {
            col.setAttribute('width', '28');
            col.style.width = '28px';
        });
    };

    const fitMonthColumns = (sheet, host, dayCount) => {
        if (!sheet || typeof sheet.setWidth !== 'function' || dayCount < 1) {
            return;
        }
        shrinkRowHeader(host);
        const nameWidth = 168;
        const rowHeaderWidth = 28;
        const total = Math.floor(host.clientWidth);
        const dayWidth = Math.max(36, Math.floor((total - nameWidth - rowHeaderWidth) / dayCount));
        sheet.setWidth(0, nameWidth);
        const dayIndexes = [];
        const dayWidths = [];
        for (let i = 1; i <= dayCount; i += 1) {
            dayIndexes.push(i);
            dayWidths.push(dayWidth);
        }
        sheet.setWidth(dayIndexes, dayWidths);
    };

    if (typeof ResizeObserver === 'function') {
        new ResizeObserver(() => {
            if (payload?.period === 'month' && worksheet) {
                fitMonthColumns(worksheet, grid, payload.dates.length);
            }
        }).observe(grid);
    }

    root.addEventListener('click', async (event) => {
        if (event.target.closest('[data-wp-roster-leave-anyway]')) {
            event.preventDefault();
            runPendingLeave();
            if (typeof wire.closeUnsavedLeaveModal === 'function') {
                wire.closeUnsavedLeaveModal();
            }
            return;
        }

        const nav = event.target.closest('[data-wp-roster-nav]');
        if (nav && dirty && !allowRosterNav) {
            event.preventDefault();
            event.stopImmediatePropagation();
            requestLeave(() => {
                allowRosterNav = true;
                nav.click();
                allowRosterNav = false;
            });
            return;
        }

        if (event.target.closest('[data-wp-roster-save]')) {
            if (!worksheet || !payload) {
                return;
            }
            if (hasInvalidCells(worksheet, payload)) {
                applyCellClasses(worksheet, payload);
                showError(payload.invalid_message || '');
                return;
            }
            showError('');
            await wire.save(collectCells(worksheet, payload));
            return;
        }

        if (event.target.closest('[data-wp-roster-menu-hours]')) {
            const url = menuHours?.dataset?.hoursUrl;
            closeMenu();
            if (url) {
                event.preventDefault();
                requestLeave(() => window.location.assign(url));
            }
            return;
        }

        if (event.target.closest('[data-wp-roster-day]')) {
            if (!worksheet || !payload || typeof wire.openDayEditor !== 'function') {
                return;
            }
            const fromMenu = Boolean(menu?.contains(event.target));
            const target = fromMenu ? menuTarget : null;
            closeMenu();
            // Jspreadsheet reset selectedCell bij mousedown buiten het grid (o.a.
            // deze knop) — gebruik de bijgehouden laatste selectie.
            const sel = target ?? lastDaySelection ?? worksheet.selectedCell;
            const colIndex = Array.isArray(sel) ? Number(sel[0]) : NaN;
            const rowIndex = Array.isArray(sel) ? Number(sel[1]) : NaN;
            const rowDef = gridRowDefs(payload)[rowIndex];
            const date = payload.dates?.[colIndex - 1];
            // Vroegere dag enkel via het menu "Corrigeren", voor wie dat mag.
            const lockedBlocked = isLockedColumn(payload, colIndex) && !(fromMenu && payload.can_correct);
            if (!rowDef || rowDef.type !== 'worker' || !date || lockedBlocked) {
                showError(payload.day_editor_hint || '');

                return;
            }
            showError('');
            await wire.openDayEditor(rowDef.worker_id, date);
            return;
        }

        const staffingHeader = event.target.closest('[data-wp-staffing-date]');
        if (staffingHeader && typeof wire.openStaffingDay === 'function') {
            if (dirty) {
                showError(payload?.unsaved_message || '');
                return;
            }
            showError('');
            await wire.openStaffingDay(staffingHeader.dataset.wpStaffingDate);
            return;
        }

        if (event.target.closest('[data-wp-roster-copy]')) {
            if (dirty) {
                showError(payload?.unsaved_message || '');
                return;
            }
            await wire.openCopyModal();
            return;
        }

        if (event.target.closest('[data-wp-roster-publish]')) {
            if (dirty) {
                showError(payload?.unsaved_message || '');
                return;
            }
            const confirmMessage = event.target.closest('[data-wp-roster-publish]')?.getAttribute('data-confirm');
            if (confirmMessage && !window.confirm(confirmMessage)) {
                return;
            }
            await wire.publish();
        }
    }, true);

    const isSafeLeaveLink = (link) => {
        if (!link || link.target === '_blank' || link.hasAttribute('download')) {
            return true;
        }
        const href = link.getAttribute('href');
        if (!href || href.startsWith('#') || href.startsWith('javascript:')) {
            return true;
        }
        const url = new URL(href, window.location.href);
        if (url.origin !== window.location.origin) {
            return false;
        }

        return url.pathname === window.location.pathname && url.search === window.location.search;
    };

    document.addEventListener('click', (event) => {
        if (!dirty || event.defaultPrevented) {
            return;
        }
        const link = event.target.closest?.('a[href]');
        if (!link || root.contains(link) && link.closest('[data-wp-roster-leave-anyway]')) {
            return;
        }
        if (isSafeLeaveLink(link)) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        const url = new URL(link.getAttribute('href'), window.location.href);
        requestLeave(() => window.location.assign(url.href));
    }, true);

    document.addEventListener('submit', (event) => {
        if (!dirty || event.defaultPrevented) {
            return;
        }
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        requestLeave(() => form.submit());
    }, true);

    window.addEventListener('beforeunload', (event) => {
        if (!dirty) {
            return;
        }
        event.preventDefault();
        event.returnValue = '';
    });

    if (typeof wire.on === 'function') {
        wire.on('roster-week-changed', (event) => {
            showError('');
            setDirty(false);
            const detail = Array.isArray(event) ? event[0] : event;
            mount(true, detail?.payload ?? null);
        });
        wire.on('roster-save-failed', (event) => {
            showError(event.message || '');
            applyCellClasses(worksheet, payload);
            markFlaggedCells(worksheet, payload, event.cells ?? []);
        });
    }

    // Tooltips (notities, vergrendeld, feestdagen, minimumbezetting via
    // data-wp-staffing-tip) draaien op de globale wp-tip-ballon (wp-tip.js).

    mount();
}

window.wpRosterSheet = { bind };
