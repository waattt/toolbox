const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
const tooltipList = [...tooltipTriggerList].map(tooltipTriggerEl => new bootstrap.Tooltip(tooltipTriggerEl));

document.querySelector('[name=autoBreakEnabled]').addEventListener('change', (event) => {
    document.querySelector('#autoBreakRangeInputs').classList.toggle('d-none', !event.currentTarget.checked);
});

// All timeline times are in minutes. Visible times must match those in index.php.
const visibleStart = 7 * 60;
const visibleEnd = 20 * 60;
const timelineStep = 5;

function parseTime(value) {
    const [hours, minutes] = value.split(':');
    return Number(hours) * 60 + Number(minutes);
}

function formatTime(value) {
    return String(Math.floor(value / 60)).padStart(2, '0') + ':' + String(value % 60).padStart(2, '0');
}

function roundTime(value) {
    return Math.round(value / timelineStep) * timelineStep;
}

function clamp(value, min, max) {
    return Math.max(min, Math.min(max, value));
}

function getPercentage(time) {
    return (clamp(time, visibleStart, visibleEnd) - visibleStart) / (visibleEnd - visibleStart) * 100.0;
}

// Messages appear above the timelines. Keep the distance to the bottom so that the edited day stays in place.
// Errors must be seen, so don't scroll for those.
const bottomDistance = sessionStorage.getItem('bottomDistance');
sessionStorage.removeItem('bottomDistance');
if (bottomDistance !== null && !document.querySelector('.alert-danger')) {
    window.scrollTo({ top: document.documentElement.scrollHeight - Number(bottomDistance), behavior: 'instant' });
}

document.querySelectorAll('.timeline').forEach((timeline) => {
    const ranges = Array.from(timeline.querySelectorAll('.timeline-range')).map((bar) => ({
        bar: bar,
        start: parseTime(bar.dataset.start),
        end: parseTime(bar.dataset.end),
        complete: bar.dataset.complete === '1',
    }));
    const cursor = timeline.querySelector('.timeline-cursor');
    let drag = null;

    function getTime(event) {
        const { left, width } = timeline.getBoundingClientRect();
        return roundTime(visibleStart + (event.clientX - left) / width * (visibleEnd - visibleStart));
    }

    function canCheckin(time) {
        return time > parseTime(timeline.dataset.checkinAfter) && time <= parseTime(timeline.dataset.checkinUntil);
    }

    function submit(parameters) {
        sessionStorage.setItem('bottomDistance', String(document.documentElement.scrollHeight - window.scrollY));
        window.location.replace('./form.php?' + new URLSearchParams({ date: timeline.dataset.date, ...parameters }));
    }

    function updateCursor(time) {
        const percentage = getPercentage(time);
        const label = cursor.querySelector('span');
        label.innerText = (canCheckin(time) ? timeline.dataset.checkinLabel + ' ' : '') + formatTime(time);
        label.classList.toggle('end-0', percentage > 80.0);
        cursor.style.left = percentage + '%';
        cursor.classList.remove('d-none');
    }

    function startDrag() {
        const { range, time } = drag;
        cursor.classList.add('d-none');

        // Ranges can't touch, so stay a minute away from others.
        const otherRanges = ranges.filter((otherRange) => otherRange !== range);
        const previousRanges = otherRanges.filter((otherRange) => otherRange.start < (range?.start ?? time));
        const nextRanges = otherRanges.filter((otherRange) => !previousRanges.includes(otherRange));
        drag.min = Math.max(visibleStart, ...previousRanges.map((previousRange) => previousRange.end + 1));
        drag.max = Math.min(visibleEnd, ...nextRanges.map((nextRange) => nextRange.start - 1));

        if (range) {
            drag.bar = range.bar;
            bootstrap.Tooltip.getInstance(range.bar).hide();
        } else {
            drag.bar = document.createElement('div');
            drag.bar.className = 'timeline-range progress-bar p-2 rounded bg-primary';
            timeline.append(drag.bar);
        }
    }

    function updateDrag(time) {
        const { range, edge, min, max } = drag;
        const offset = time - drag.time;

        if (!range) {
            drag.start = clamp(Math.min(drag.time, time), min, max);
            drag.end = clamp(Math.max(drag.time, time), min, max);
        } else if (edge === 'start') {
            drag.start = clamp(roundTime(range.start + offset), min, range.end - 1);
            drag.end = range.end;
        } else if (edge === 'end') {
            drag.start = range.start;
            drag.end = clamp(roundTime(range.end + offset), range.start + 1, max);
        } else {
            const duration = range.end - range.start;
            drag.start = clamp(roundTime(range.start + offset), min, max - duration);
            drag.end = drag.start + duration;
        }

        drag.bar.style.left = getPercentage(drag.start) + '%';
        drag.bar.style.width = (getPercentage(drag.end) - getPercentage(drag.start)) + '%';
        drag.bar.innerText = formatTime(drag.start) + ' - ' + formatTime(drag.end);
    }

    function submitDrag() {
        const { range, edge, start, end } = drag;
        const parameters = { action: 'saveRange', start: formatTime(start) };
        if (range) {
            parameters.originalStart = formatTime(range.start);
        }
        if (!range || range.complete || edge === 'end') {
            parameters.end = formatTime(end);
        }
        submit(parameters);
    }

    timeline.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 || !event.isPrimary || event.target.closest('.timeline-remove')) {
            return;
        }

        drag = {
            range: ranges.find((range) => range.bar.contains(event.target)),
            edge: event.target.dataset.edge,
            time: getTime(event),
        };
        timeline.setPointerCapture(event.pointerId);
    });
    timeline.addEventListener('pointermove', (event) => {
        const time = getTime(event);
        if (!drag) {
            updateCursor(time);
            return;
        }

        // An incomplete range has no end to move along.
        if (drag.range && !drag.range.complete && !drag.edge) {
            return;
        }

        if (!drag.bar) {
            if (time === drag.time) {
                return;
            }
            startDrag();
        }
        updateDrag(time);
    });
    timeline.addEventListener('pointerup', (event) => {
        if (drag?.bar) {
            submitDrag();
        } else if (drag && !drag.edge && getTime(event) === drag.time && canCheckin(drag.time)) {
            submit({ action: 'checkin', start: formatTime(drag.time) });
        }
        drag = null;
    });
    timeline.addEventListener('pointercancel', () => {
        if (drag?.bar) {
            window.location.reload();
        }
        drag = null;
    });
    timeline.addEventListener('pointerleave', () => {
        cursor.classList.add('d-none');
    });
});
