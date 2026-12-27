document.addEventListener("DOMContentLoaded", () => {
    const calendarDays = document.getElementById("eventCalendarDays");
    const monthLabel = document.getElementById("scheduleMonthLabel");
    const prevMonthBtn = document.getElementById("scheduleMonthPrev");
    const nextMonthBtn = document.getElementById("scheduleMonthNext");
    const todayBtn = document.getElementById("scheduleTodayBtn");
    const filterButtons = Array.from(document.querySelectorAll("[data-schedule-filter]"));
    const countAllEl = document.getElementById("calCountAll");
    const countBookedEl = document.getElementById("calCountBooked");
    const countPendingEl = document.getElementById("calCountPending");
    const countVisitsEl = document.getElementById("calCountVisits");

    const dayModalEl = document.getElementById("calDayModal");
    const dayModalEyebrow = document.getElementById("calDayModalEyebrow");
    const dayModalTitle = document.getElementById("calDayModalTitle");
    const dayModalSub = document.getElementById("calDayModalSub");
    const dayModalList = document.getElementById("calDayModalList");
    const dayModal = dayModalEl && window.bootstrap?.Modal
        ? window.bootstrap.Modal.getOrCreateInstance(dayModalEl)
        : null;

    if (!calendarDays || !monthLabel) {
        return;
    }

    const VISIBLE_STATUSES = new Set(["approved", "pending", "visit"]);

    const rawEvents = Array.isArray(window.EMARIOH_SCHEDULE_EVENTS)
        ? window.EMARIOH_SCHEDULE_EVENTS
        : [];

    const allEvents = rawEvents
        .filter((ev) => ev && typeof ev.date === "string" && /^\d{4}-\d{2}-\d{2}$/.test(ev.date) && VISIBLE_STATUSES.has(ev.status))
        .sort((a, b) => {
            if (a.date !== b.date) {
                return a.date.localeCompare(b.date);
            }
            return (Number(a.timeSort) || 0) - (Number(b.timeSort) || 0);
        });

    const today = new Date();
    const todayIso = toISODate(today);

    let currentMonth = new Date(today.getFullYear(), today.getMonth(), 1);
    let activeFilter = "all";

    function escapeHtml(value = "") {
        return String(value || "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#39;");
    }

    function pad2(num) {
        return String(num).padStart(2, "0");
    }

    function toISODate(date) {
        return `${date.getFullYear()}-${pad2(date.getMonth() + 1)}-${pad2(date.getDate())}`;
    }

    function parseISODate(iso) {
        const [y, m, d] = iso.split("-").map(Number);
        return new Date(y, m - 1, d);
    }

    function getMonthKey(date) {
        return `${date.getFullYear()}-${pad2(date.getMonth() + 1)}`;
    }

    function formatMonthYear(date) {
        return date.toLocaleDateString("en-US", { month: "long", year: "numeric" });
    }

    function formatFullDate(iso) {
        return parseISODate(iso).toLocaleDateString("en-US", {
            weekday: "long",
            month: "short",
            day: "numeric",
            year: "numeric"
        });
    }

    function formatShortDate(iso) {
        return parseISODate(iso).toLocaleDateString("en-US", {
            month: "short",
            day: "numeric",
            year: "numeric"
        });
    }

    function getMonthEvents(includeAllStatuses = false) {
        const monthPrefix = getMonthKey(currentMonth);
        return allEvents.filter((ev) => {
            if (!ev.date.startsWith(monthPrefix)) {
                return false;
            }
            if (!includeAllStatuses && activeFilter !== "all" && ev.status !== activeFilter) {
                return false;
            }
            return true;
        });
    }

    function getStatusDisplay(ev) {
        if (ev.status === "visit") {
            return { label: "Office Visit", modifier: "visit" };
        }
        if (ev.status === "pending") {
            return { label: "Pending", modifier: "pending" };
        }
        if (ev.rawStatus === "completed") {
            return { label: "Completed", modifier: "booked" };
        }
        return { label: "Booked", modifier: "booked" };
    }

    function formatDaySummaryText(dayEvents) {
        if (!dayEvents.length) {
            return "Open date — no bookings or office visits scheduled";
        }
        const visitCount = dayEvents.filter((ev) => ev.status === "visit").length;
        const bookingCount = dayEvents.length - visitCount;
        const parts = [];
        if (bookingCount > 0) {
            parts.push(`${bookingCount} ${bookingCount === 1 ? "booking" : "bookings"}`);
        }
        if (visitCount > 0) {
            parts.push(`${visitCount} ${visitCount === 1 ? "office visit" : "office visits"}`);
        }
        return `${parts.join(" · ")} scheduled`;
    }

    function openDayModal(iso) {
        if (!dayModal || !dayModalList) {
            return;
        }

        const dayEvents = getMonthEvents(false).filter((ev) => ev.date === iso);
        const isTodayDate = iso === todayIso;

        if (dayModalEyebrow) {
            dayModalEyebrow.textContent = isTodayDate ? "Selected Date · Today" : "Selected Date";
        }
        if (dayModalTitle) {
            dayModalTitle.textContent = formatFullDate(iso);
        }
        if (dayModalSub) {
            dayModalSub.textContent = formatDaySummaryText(dayEvents);
        }

        if (!dayEvents.length) {
            dayModalList.innerHTML = `
                <div class="cal-side-empty">
                    <span class="cal-side-empty__icon" aria-hidden="true"><i class="bi bi-calendar-check"></i></span>
                    <h4>Open Date</h4>
                    <p>No bookings or office visits scheduled for ${escapeHtml(formatShortDate(iso))}.</p>
                </div>
            `;
        } else {
            dayModalList.innerHTML = dayEvents.map((ev) => {
                const statusInfo = getStatusDisplay(ev);
                if (ev.status === "visit") {
                    const eventSummary = [ev.eventType, ev.eventDateLabel, ev.guests]
                        .filter(Boolean)
                        .map((part) => escapeHtml(part))
                        .join(" · ");
                    return `
                        <article class="cal-agenda-card cal-agenda-card--visit">
                            <div class="cal-agenda-card__top">
                                <span class="cal-ref-text">${escapeHtml(ev.reference || "Booking")}</span>
                                <span class="cal-status-pill cal-status-pill--visit">
                                    <i class="bi bi-building-check" aria-hidden="true"></i>
                                    <span>Office Visit</span>
                                </span>
                            </div>
                            <h3 class="cal-agenda-card__title">Client Office Visit</h3>
                            <p class="cal-agenda-card__client">${escapeHtml(ev.client)}${ev.mobile ? ` · ${escapeHtml(ev.mobile)}` : ""}</p>
                            <div class="cal-agenda-meta">
                                <div class="cal-agenda-meta__row">
                                    <i class="bi bi-clock" aria-hidden="true"></i>
                                    <span>Visit Time: <strong>${escapeHtml(ev.time)}</strong></span>
                                </div>
                                <div class="cal-agenda-meta__row">
                                    <i class="bi bi-stars" aria-hidden="true"></i>
                                    <span>Event: <strong>${eventSummary}</strong></span>
                                </div>
                                <div class="cal-agenda-meta__row">
                                    <i class="bi bi-journal-richtext" aria-hidden="true"></i>
                                    <span>${escapeHtml(ev.packageName)}</span>
                                </div>
                            </div>
                            <div class="cal-agenda-card__foot">
                                <span></span>
                                <a class="cal-open-link" href="admin-bookings.php">
                                    <span>Open Bookings</span>
                                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                </a>
                            </div>
                        </article>
                    `;
                }

                const visitRowHtml = ev.coordinationLabel
                    ? `
                        <div class="cal-agenda-meta__row">
                            <i class="bi bi-building-check" aria-hidden="true"></i>
                            <span>Office Visit: <strong>${escapeHtml(ev.coordinationLabel)}</strong></span>
                        </div>
                    `
                    : "";

                return `
                    <article class="cal-agenda-card">
                        <div class="cal-agenda-card__top">
                            <span class="cal-ref-text">${escapeHtml(ev.reference || "Booking")}</span>
                            <span class="cal-status-pill cal-status-pill--${statusInfo.modifier}">${escapeHtml(statusInfo.label)}</span>
                        </div>
                        <h3 class="cal-agenda-card__title">${escapeHtml(ev.eventType)}</h3>
                        <p class="cal-agenda-card__client">${escapeHtml(ev.client)}${ev.mobile ? ` · ${escapeHtml(ev.mobile)}` : ""}</p>
                        <div class="cal-agenda-meta">
                            <div class="cal-agenda-meta__row">
                                <i class="bi bi-clock" aria-hidden="true"></i>
                                <span>${escapeHtml(ev.time)} · <strong>${escapeHtml(ev.guests)}</strong></span>
                            </div>
                            <div class="cal-agenda-meta__row">
                                <i class="bi bi-journal-richtext" aria-hidden="true"></i>
                                <span>${escapeHtml(ev.packageName)}</span>
                            </div>
                            <div class="cal-agenda-meta__row">
                                <i class="bi bi-geo-alt" aria-hidden="true"></i>
                                <span>${escapeHtml(ev.venue)}</span>
                            </div>
                            ${visitRowHtml}
                        </div>
                        <div class="cal-agenda-card__foot">
                            <span></span>
                            <a class="cal-open-link" href="admin-bookings.php">
                                <span>Open Bookings</span>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                        </div>
                    </article>
                `;
            }).join("");
        }

        dayModal.show();
    }

    function renderCalendar() {
        const monthName = formatMonthYear(currentMonth);
        monthLabel.textContent = monthName;

        if (todayBtn) {
            const isCurrentMonth = currentMonth.getFullYear() === today.getFullYear()
                && currentMonth.getMonth() === today.getMonth();
            todayBtn.hidden = isCurrentMonth;
        }

        const monthAll = getMonthEvents(true);
        const monthBooked = monthAll.filter((ev) => ev.status === "approved").length;
        const monthPending = monthAll.filter((ev) => ev.status === "pending").length;
        const monthVisits = monthAll.filter((ev) => ev.status === "visit").length;

        if (countAllEl) countAllEl.textContent = String(monthAll.length);
        if (countBookedEl) countBookedEl.textContent = String(monthBooked);
        if (countPendingEl) countPendingEl.textContent = String(monthPending);
        if (countVisitsEl) countVisitsEl.textContent = String(monthVisits);

        filterButtons.forEach((btn) => {
            const isSelected = btn.dataset.scheduleFilter === activeFilter;
            btn.classList.toggle("is-active", isSelected);
            btn.setAttribute("aria-pressed", String(isSelected));
        });

        const filteredMonthEvents = getMonthEvents(false);
        const eventsByDate = new Map();
        filteredMonthEvents.forEach((ev) => {
            if (!eventsByDate.has(ev.date)) {
                eventsByDate.set(ev.date, []);
            }
            eventsByDate.get(ev.date).push(ev);
        });

        const year = currentMonth.getFullYear();
        const month = currentMonth.getMonth();
        const firstDayOfWeek = new Date(year, month, 1).getDay();
        const daysInMonth = new Date(year, month + 1, 0).getDate();
        const daysInPrevMonth = new Date(year, month, 0).getDate();

        const totalCells = Math.ceil((firstDayOfWeek + daysInMonth) / 7) * 7;
        const cellHtml = [];

        for (let i = 0; i < totalCells; i += 1) {
            let cellDate;
            let isOutside = false;

            if (i < firstDayOfWeek) {
                const dayNum = daysInPrevMonth - firstDayOfWeek + i + 1;
                cellDate = new Date(year, month - 1, dayNum);
                isOutside = true;
            } else if (i >= firstDayOfWeek + daysInMonth) {
                const dayNum = i - (firstDayOfWeek + daysInMonth) + 1;
                cellDate = new Date(year, month + 1, dayNum);
                isOutside = true;
            } else {
                const dayNum = i - firstDayOfWeek + 1;
                cellDate = new Date(year, month, dayNum);
            }

            const iso = toISODate(cellDate);
            const isToday = iso === todayIso && !isOutside;
            const dayEvents = isOutside ? [] : (eventsByDate.get(iso) || []);

            const classes = ["cal-cell"];
            if (isOutside) classes.push("cal-cell--outside");
            if (isToday) classes.push("cal-cell--today");

            const visibleChips = dayEvents.slice(0, 2).map((ev) => {
                if (ev.status === "visit") {
                    return `
                        <span class="cal-event-chip cal-event-chip--visit" title="${escapeHtml(`Office Visit — ${ev.client} (${ev.time}) · ${ev.eventType}`)}">
                            <span class="cal-event-chip__title"><i class="bi bi-building-check" aria-hidden="true"></i><span>Office Visit</span></span>
                            <span class="cal-event-chip__sub">${escapeHtml(ev.client)} · ${escapeHtml(ev.time)}</span>
                        </span>
                    `;
                }
                const mod = ev.status === "pending" ? "pending" : "booked";
                return `
                    <span class="cal-event-chip cal-event-chip--${mod}" title="${escapeHtml(`${ev.eventType} — ${ev.client} (${ev.time})`)}">
                        <span class="cal-event-chip__title">${escapeHtml(ev.eventType)}</span>
                        <span class="cal-event-chip__sub">${escapeHtml(ev.client)} · ${escapeHtml(ev.time)}</span>
                    </span>
                `;
            }).join("");

            const overflowCount = dayEvents.length > 2
                ? `<span class="cal-cell__more">+${dayEvents.length - 2} more</span>`
                : "";

            cellHtml.push(`
                <button
                    type="button"
                    class="${classes.join(" ")}"
                    ${isOutside ? "disabled tabindex=\"-1\"" : `data-cal-date="${iso}"`}
                    aria-label="${escapeHtml(formatFullDate(iso))}${dayEvents.length ? `, ${escapeHtml(formatDaySummaryText(dayEvents))}` : ""}"
                >
                    <span class="cal-cell__top">
                        <span class="cal-cell__num">${cellDate.getDate()}</span>
                        ${isToday ? '<span class="cal-today-tag">Today</span>' : ""}
                    </span>
                    ${dayEvents.length ? `<span class="cal-cell__events">${visibleChips}${overflowCount}</span>` : ""}
                </button>
            `);
        }

        calendarDays.innerHTML = cellHtml.join("");
    }

    prevMonthBtn?.addEventListener("click", () => {
        currentMonth = new Date(currentMonth.getFullYear(), currentMonth.getMonth() - 1, 1);
        renderCalendar();
    });

    nextMonthBtn?.addEventListener("click", () => {
        currentMonth = new Date(currentMonth.getFullYear(), currentMonth.getMonth() + 1, 1);
        renderCalendar();
    });

    todayBtn?.addEventListener("click", () => {
        currentMonth = new Date(today.getFullYear(), today.getMonth(), 1);
        renderCalendar();
    });

    filterButtons.forEach((button) => {
        button.addEventListener("click", () => {
            activeFilter = button.dataset.scheduleFilter || "all";
            renderCalendar();
        });
    });

    calendarDays.addEventListener("click", (event) => {
        const cell = event.target.closest("[data-cal-date]");
        if (!cell) {
            return;
        }
        const clickedIso = cell.dataset.calDate || "";
        if (clickedIso) {
            openDayModal(clickedIso);
        }
    });

    renderCalendar();
});
