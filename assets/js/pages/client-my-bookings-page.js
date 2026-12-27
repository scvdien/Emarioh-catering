document.addEventListener("DOMContentLoaded", () => {
    const bookingSection = document.getElementById("bookingRequestsSection");
    const bookingStatusSelect = document.getElementById("bookingStatusSelect");
    const tabButtons = Array.from(document.querySelectorAll("#bookingStatusTabs .nav-link"));
    const modalElement = document.getElementById("bookingCancelModal");
    const modalTitle = document.getElementById("bookingCancelModalLabel");
    const modalText = document.getElementById("bookingCancelModalText");
    const confirmButton = document.getElementById("bookingCancelConfirmButton");
    const cancelModal = modalElement && window.bootstrap?.Modal
        ? window.bootstrap.Modal.getOrCreateInstance(modalElement)
        : null;
    const summaryModalElement = document.getElementById("bookingSummaryModal");
    const summaryModalStatus = document.getElementById("summaryModalStatus");
    const summaryModalTierPrice = document.getElementById("summaryModalTierPrice");
    const summaryModalBalance = document.getElementById("summaryModalBalance");
    const summaryModalNotesWrap = document.getElementById("summaryModalNotesWrap");
    const summaryModalMenuGrid = document.getElementById("summaryModalMenuGrid");
    const summaryModalNotes = document.getElementById("summaryModalNotes");
    const summaryModalAddonsWrap = document.getElementById("summaryModalAddonsWrap");
    const summaryModalAddonsList = document.getElementById("summaryModalAddonsList");
    const summaryModalAddonsTotal = document.getElementById("summaryModalAddonsTotal");
    const coordCard = document.getElementById("summaryModalCoordinationCard");
    const coordStatusBadge = document.getElementById("coordinationStatusBadge");
    const coordDeadlineBanner = document.getElementById("coordinationDeadlineBanner");
    const coordDeadlineText = document.getElementById("coordinationDeadlineText");
    const coordScheduledView = document.getElementById("coordinationScheduledView");
    const coordScheduledLabel = document.getElementById("coordinationScheduledLabel");
    const coordPassRef = document.getElementById("coordinationPassRef");
    const coordDownloadSlipBtn = document.getElementById("coordinationDownloadSlipBtn");
    const coordForm = document.getElementById("coordinationScheduleForm");
    const coordBookingIdInput = document.getElementById("coordinationBookingId");
    const coordDateInput = document.getElementById("coordinationDateInput");
    const coordDateSlots = document.getElementById("coordinationDateSlots");
    const coordTimeInput = document.getElementById("coordinationTimeInput");
    const coordDateHint = document.getElementById("coordinationDateHint");
    const coordSaveBtn = document.getElementById("coordinationSaveBtn");
    const coordFeedback = document.getElementById("coordinationFeedback");
    const summaryDownloadPdfBtn = document.getElementById("summaryModalDownloadPdfBtn");
    let pendingCancellation = null;
    let activeViewButton = null;
    let coordSlotsFetchSeq = 0;
    let loadedCoordSlots = [];

    if (!bookingSection || !confirmButton) {
        return;
    }

    const toIsoDate = (dateObj) => {
        const year = dateObj.getFullYear();
        const month = String(dateObj.getMonth() + 1).padStart(2, "0");
        const day = String(dateObj.getDate()).padStart(2, "0");
        return `${year}-${month}-${day}`;
    };

    const formatReadableIsoDate = (isoString) => {
        if (!isoString || !/^\d{4}-\d{2}-\d{2}$/.test(isoString)) {
            return "";
        }
        const [y, m, d] = isoString.split("-").map(Number);
        const dt = new Date(y, m - 1, d);
        if (Number.isNaN(dt.getTime())) {
            return isoString;
        }
        return dt.toLocaleDateString("en-US", {
            month: "short",
            day: "numeric",
            year: "numeric"
        });
    };

    const setCoordFeedback = (message = "", tone = "") => {
        if (!coordFeedback) return;
        coordFeedback.textContent = message;
        coordFeedback.classList.remove("is-success", "is-error");
        if (tone === "success") coordFeedback.classList.add("is-success");
        if (tone === "error") coordFeedback.classList.add("is-error");
        coordFeedback.hidden = !message;
    };

    const escapeHtmlText = (value) => String(value || "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");

    const renderCoordSlotButtons = (dates, selectedIso = "") => {
        loadedCoordSlots = Array.isArray(dates) ? dates : [];
        if (!coordDateSlots || !coordDateInput) return;

        const validSet = new Set(loadedCoordSlots.map((item) => item.iso));
        const activeIso = selectedIso && validSet.has(selectedIso)
            ? selectedIso
            : (loadedCoordSlots[0]?.iso || "");
        coordDateInput.value = activeIso;

        if (!loadedCoordSlots.length) {
            coordDateSlots.innerHTML = `<p class="coord-slots-empty">No available office visit dates remain before the 3-day preparation cutoff. Please contact our office directly for urgent coordination.</p>`;
            if (coordTimeInput) coordTimeInput.disabled = true;
            if (coordSaveBtn) coordSaveBtn.disabled = true;
            return;
        }

        if (coordTimeInput) coordTimeInput.disabled = false;
        if (coordSaveBtn) coordSaveBtn.disabled = false;

        coordDateSlots.innerHTML = loadedCoordSlots.map((item) => {
            const isSelected = item.iso === activeIso;
            return `
                <button
                    type="button"
                    class="coord-slot-btn${isSelected ? " is-selected" : ""}"
                    data-coord-resched-slot="${escapeHtmlText(item.iso)}"
                    role="radio"
                    aria-checked="${isSelected ? "true" : "false"}"
                    title="${escapeHtmlText(item.full_label || item.iso)}"
                >
                    <span class="coord-slot-btn__day">${escapeHtmlText(item.weekday || "")}</span>
                    <strong class="coord-slot-btn__date">${escapeHtmlText(item.short_label || item.iso)}</strong>
                </button>
            `;
        }).join("");
    };

    const loadCoordSlotsForBooking = async (bookingId, eventDateIso, preferredDateIso = "") => {
        if (!coordDateSlots || !coordDateInput) return;
        coordSlotsFetchSeq += 1;
        const mySeq = coordSlotsFetchSeq;

        coordDateSlots.innerHTML = `<p class="coord-slots-loading"><span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Loading available office visit dates...</p>`;
        if (coordSaveBtn) coordSaveBtn.disabled = true;

        try {
            const rawUrl = `api/bookings/coordination-slots.php?booking_id=${encodeURIComponent(bookingId)}&event_date=${encodeURIComponent(eventDateIso)}`;
            const resolvedUrl = window.EmariohRuntime?.resolveUrl
                ? window.EmariohRuntime.resolveUrl(rawUrl)
                : rawUrl;
            const response = await fetch(resolvedUrl, {
                method: "GET",
                headers: { Accept: "application/json" },
                credentials: "same-origin"
            });
            const payload = await response.json();
            if (mySeq !== coordSlotsFetchSeq) return;
            if (!response.ok || payload?.ok === false) {
                throw new Error(payload?.message || "Could not load available visit dates.");
            }

            renderCoordSlotButtons(payload.dates || [], preferredDateIso);

            if (coordDateHint) {
                if (payload.is_unpaid_capped && payload.reservation_expires_label) {
                    coordDateHint.textContent = `Unpaid hold deadline: ${payload.reservation_expires_label}. Choose your office visit date carefully — once confirmed, the schedule is fixed.`;
                } else if (payload.hard_max_label) {
                    coordDateHint.textContent = `System-available dates up to ${payload.hard_max_label} (at least ${payload.cutoff_days || 3} days before your event). Once confirmed, the office visit schedule is fixed.`;
                } else {
                    coordDateHint.textContent = "Office visits must be scheduled at least 3 days before your event date and are fixed once confirmed.";
                }
            }
        } catch (error) {
            if (mySeq !== coordSlotsFetchSeq) return;
            coordDateSlots.innerHTML = `<p class="coord-slots-empty">${escapeHtmlText(error?.message || "Could not load available office visit dates.")}</p>`;
            if (coordSaveBtn) coordSaveBtn.disabled = true;
        }
    };

    const syncCoordCardUI = (viewButton) => {
        if (!coordCard || !viewButton) return;
        const data = viewButton.dataset;
        const bookingStatus = String(data.bookingStatus || "").trim().toLowerCase();
        const isApproved = bookingStatus === "approved";
        const isPending = bookingStatus === "pending_review";
        const coordDate = String(data.coordinationDate || "").trim();
        const coordTime = String(data.coordinationTime || "").trim();
        const coordLabel = String(data.coordinationLabel || "").trim();
        const eventDateIso = String(data.eventDateIso || "").trim();
        const expiresLabel = String(data.reservationExpiresLabel || "").trim();
        const amountPaidNum = Number.parseFloat(String(data.amountPaid || "0").replace(/,/g, "")) || 0;
        const hasSchedule = Boolean(coordDate && coordLabel);

        coordCard.hidden = !isApproved && !(isPending && hasSchedule);
        setCoordFeedback("");

        if (coordCard.hidden) {
            return;
        }

        if (coordPassRef) {
            coordPassRef.textContent = data.reference || "-";
        }
        if (coordBookingIdInput) {
            coordBookingIdInput.value = data.bookingId || "";
        }

        if (coordDeadlineBanner && coordDeadlineText) {
            const showDeadline = isApproved && amountPaidNum <= 0.009 && Boolean(expiresLabel);
            coordDeadlineBanner.hidden = !showDeadline;
            if (showDeadline) {
                coordDeadlineText.innerHTML = `<strong>Reservation Hold Deadline:</strong> Settle your down payment online or during your office visit on or before <strong>${escapeHtmlText(expiresLabel)}</strong> to lock your event date. Unpaid bookings automatically expire after this date.`;
            }
        }

        if (coordTimeInput) {
            const matchingOption = Array.from(coordTimeInput.options).some((opt) => opt.value === coordTime);
            coordTimeInput.value = matchingOption ? coordTime : "10:00";
        }

        if (coordStatusBadge) {
            coordStatusBadge.classList.toggle("coord-status-badge--set", hasSchedule && isApproved);
            coordStatusBadge.classList.toggle("coord-status-badge--pending", !hasSchedule || isPending);
            coordStatusBadge.textContent = isPending
                ? "Pending Approval"
                : (hasSchedule ? "Scheduled (Fixed)" : "Not Scheduled Yet");
        }

        // One-time schedule picker only for legacy approved bookings with no office visit set yet.
        // Once scheduled, office visit dates are fixed and cannot be rescheduled online.
        const showForm = isApproved && !hasSchedule;

        if (coordScheduledView) {
            coordScheduledView.hidden = showForm || !hasSchedule;
        }
        if (coordScheduledLabel) {
            coordScheduledLabel.textContent = hasSchedule ? coordLabel : "-";
        }
        if (coordDownloadSlipBtn) {
            const canDownloadSlip = isApproved && Boolean(data.bookingId) && hasSchedule;
            coordDownloadSlipBtn.hidden = !canDownloadSlip;
            if (canDownloadSlip) {
                const slipPath = `api/bookings/download-pass.php?booking_id=${encodeURIComponent(data.bookingId)}`;
                coordDownloadSlipBtn.href = window.EmariohRuntime?.resolveUrl
                    ? window.EmariohRuntime.resolveUrl(slipPath)
                    : slipPath;
            } else {
                coordDownloadSlipBtn.href = "#";
            }
        }
        if (coordForm) {
            coordForm.hidden = !showForm;
        }

        if (showForm && data.bookingId && eventDateIso) {
            void loadCoordSlotsForBooking(data.bookingId, eventDateIso, "");
        }
    };

    const formatCompactCoordLabel = (coordDate, coordTime, fallbackLabel) => {
        if (coordDate && /^\d{4}-\d{2}-\d{2}$/.test(coordDate)) {
            const readableDate = formatReadableIsoDate(coordDate);
            if (coordTime && /^\d{2}:\d{2}/.test(coordTime)) {
                const [hStr, mStr] = coordTime.split(":");
                const h = Number.parseInt(hStr, 10);
                const ampm = h >= 12 ? "PM" : "AM";
                const displayH = h % 12 || 12;
                return `${readableDate} · ${displayH}:${mStr} ${ampm}`;
            }
            return readableDate;
        }
        return fallbackLabel;
    };

    const updateBookingRowCoordPill = (viewButton, coordLabel) => {
        const row = viewButton?.closest("tr");
        if (!row) return;
        const pill = row.querySelector(".coord-row-pill");
        if (!pill) return;

        const compactLabel = formatCompactCoordLabel(
            viewButton.dataset.coordinationDate || "",
            viewButton.dataset.coordinationTime || "",
            coordLabel
        );
        pill.classList.remove("coord-row-pill--pending", "coord-row-pill--set");
        pill.classList.add("coord-row-pill--set");
        pill.innerHTML = `<i class="bi bi-building-check" aria-hidden="true"></i><span>Visit: ${escapeHtmlText(compactLabel)}</span>`;
    };

    const renderSummaryAddons = (rawAddonsJson, rawAddonsTotal) => {
        if (!summaryModalAddonsWrap || !summaryModalAddonsList) return;
        let addons = [];
        try {
            const parsed = JSON.parse(rawAddonsJson || "[]");
            addons = Array.isArray(parsed) ? parsed : [];
        } catch (_) {
            addons = [];
        }

        if (addons.length === 0) {
            summaryModalAddonsWrap.hidden = true;
            summaryModalAddonsList.innerHTML = "";
            if (summaryModalAddonsTotal) {
                summaryModalAddonsTotal.hidden = true;
                summaryModalAddonsTotal.textContent = "";
            }
            return;
        }

        summaryModalAddonsWrap.hidden = false;
        const totalNum = Number.parseFloat(String(rawAddonsTotal || "0")) || 0;
        if (summaryModalAddonsTotal) {
            if (totalNum > 0.009) {
                summaryModalAddonsTotal.hidden = false;
                summaryModalAddonsTotal.textContent = `Total: PHP ${totalNum.toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            } else {
                summaryModalAddonsTotal.hidden = false;
                summaryModalAddonsTotal.textContent = "Price TBD at office visit";
            }
        }

        summaryModalAddonsList.innerHTML = addons.map((item) => {
            const isPriced = item.status === "priced";
            const qty = Number(item.quantity || 1);
            const qtyText = qty > 1 ? ` × ${qty}` : "";
            const specsHtml = item.specs_note
                ? `<span class="cbs-addon-row__specs">${escapeHtmlText(item.specs_note)}</span>`
                : "";
            const priceHtml = isPriced
                ? `<strong class="cbs-addon-row__price">${escapeHtmlText(item.line_total_label || "")}</strong>`
                : `<span class="cbs-addon-row__pending">Price TBD at office visit</span>`;

            return `
                <div class="cbs-addon-row">
                    <div class="cbs-addon-row__info">
                        <strong>${escapeHtmlText(item.item_name)}${qtyText}</strong>
                        ${specsHtml}
                    </div>
                    ${priceHtml}
                </div>
            `;
        }).join("");
    };

    const renderSummaryMenuAndNotes = (rawNotes) => {
        if (!summaryModalNotesWrap) return;
        const text = String(rawNotes || "").trim();
        if (!text) {
            summaryModalNotesWrap.hidden = true;
            if (summaryModalMenuGrid) {
                summaryModalMenuGrid.innerHTML = "";
                summaryModalMenuGrid.hidden = true;
            }
            if (summaryModalNotes) {
                summaryModalNotes.textContent = "";
                summaryModalNotes.hidden = true;
            }
            return;
        }

        const lines = text.split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
        const menuItems = [];
        const extraLines = [];

        lines.forEach((line) => {
            if (/selected menu choices\s*:?\s*$/i.test(line)) {
                return;
            }
            const bulletMatch = line.match(/^(?:[•\-\*]\s*)([^:]{2,36}):\s*(.+)$/);
            if (bulletMatch && (/^[•\-\*]/.test(line) || /dish|soup|salad|noodle|pasta|dessert|drink|beverage|rice|appetizer|main/i.test(bulletMatch[1]))) {
                menuItems.push({
                    category: bulletMatch[1].trim(),
                    dish: bulletMatch[2].trim()
                });
            } else {
                extraLines.push(line);
            }
        });

        if (summaryModalMenuGrid) {
            if (menuItems.length > 0) {
                summaryModalMenuGrid.innerHTML = menuItems.map((item) => (
                    `<div class="cbs-menu-item">` +
                    `<span class="cbs-menu-item__cat">${escapeHtmlText(item.category)}</span>` +
                    `<strong class="cbs-menu-item__val">${escapeHtmlText(item.dish)}</strong>` +
                    `</div>`
                )).join("");
                summaryModalMenuGrid.hidden = false;
            } else {
                summaryModalMenuGrid.innerHTML = "";
                summaryModalMenuGrid.hidden = true;
            }
        }

        if (summaryModalNotes) {
            const extraText = extraLines.join("\n").trim();
            summaryModalNotes.textContent = extraText;
            summaryModalNotes.hidden = !extraText;
        }

        summaryModalNotesWrap.hidden = menuItems.length === 0 && extraLines.length === 0;
    };

    if (bookingStatusSelect && tabButtons.length) {
        bookingStatusSelect.addEventListener("change", () => {
            const selectedId = bookingStatusSelect.value;
            const targetButton = document.getElementById(selectedId);

            if (targetButton) {
                const tabInstance = window.bootstrap?.Tab
                    ? window.bootstrap.Tab.getOrCreateInstance(targetButton)
                    : null;

                if (tabInstance) {
                    tabInstance.show();
                } else {
                    targetButton.click();
                }

                const targetPaneSelector = targetButton.getAttribute("data-bs-target");
                if (targetPaneSelector) {
                    document.querySelectorAll(".tab-pane").forEach((pane) => {
                        pane.classList.remove("show", "active");
                    });
                    const targetPane = document.querySelector(targetPaneSelector);
                    if (targetPane) {
                        targetPane.classList.add("show", "active");
                    }
                }
            }
        });

        tabButtons.forEach((button) => {
            button.addEventListener("shown.bs.tab", () => {
                if (bookingStatusSelect.value !== button.id) {
                    bookingStatusSelect.value = button.id;
                }
            });
        });
    }

    bookingSection.addEventListener("click", (event) => {
        const viewButton = event.target.closest("[data-booking-view]");
        if (viewButton) {
            activeViewButton = viewButton;
            const data = viewButton.dataset;
            const summaryModal = summaryModalElement && window.bootstrap?.Modal
                ? window.bootstrap.Modal.getOrCreateInstance(summaryModalElement)
                : null;

            const setField = (id, val) => {
                const el = document.getElementById(id);
                if (el) el.textContent = val || "-";
            };

            setField("summaryModalLabel", `${data.eventType || "Event"} Celebration`);
            setField("summaryModalRef", data.reference);
            setField("summaryModalSchedule", data.eventDate);
            setField("summaryModalVenue", data.venue);
            setField("summaryModalGuests", data.guests);
            setField("summaryModalPackage", data.package);

            if (summaryModalStatus) {
                const sClass = String(data.statusClass || "pending").trim() || "pending";
                summaryModalStatus.className = `status-pill status-pill--${sClass}`;
                summaryModalStatus.textContent = data.statusLabel || "Pending";
            }

            if (summaryModalTierPrice) {
                const pkgNorm = String(data.package || "").toLowerCase().replace(/\s+/g, "");
                const tierRaw = String(data.tierPrice || "").trim();
                const tierNorm = tierRaw.toLowerCase().replace(/\s+/g, "");
                const isRedundant = !tierRaw || (tierNorm && pkgNorm.includes(tierNorm));
                summaryModalTierPrice.textContent = isRedundant ? "" : `Tier: ${tierRaw}`;
                summaryModalTierPrice.hidden = isRedundant;
            }

            setField("summaryModalInvoice", data.invoiceNumber ? `Invoice: ${data.invoiceNumber}` : "Invoice on file");
            setField("summaryModalPaid", `PHP ${data.amountPaid || "0.00"}`);

            if (summaryModalBalance) {
                const numericBal = Number.parseFloat(String(data.balanceDue || "0").replace(/,/g, ""));
                if (Number.isFinite(numericBal) && numericBal > 0.009) {
                    summaryModalBalance.textContent = `Balance: PHP ${data.balanceDue}`;
                    summaryModalBalance.hidden = false;
                } else {
                    summaryModalBalance.textContent = "";
                    summaryModalBalance.hidden = true;
                }
            }

            renderSummaryAddons(data.addons || "[]", data.addonsTotal || "0");
            renderSummaryMenuAndNotes(data.notes || "");

            const normalizedStatus = String(data.bookingStatus || "").trim().toLowerCase();
            if (summaryDownloadPdfBtn) {
                const canDownload = Boolean(data.bookingId) && (normalizedStatus === "approved" || normalizedStatus === "completed");
                summaryDownloadPdfBtn.hidden = !canDownload;
                if (canDownload) {
                    const passPath = `api/bookings/download-pass.php?booking_id=${encodeURIComponent(data.bookingId)}`;
                    summaryDownloadPdfBtn.href = window.EmariohRuntime?.resolveUrl
                        ? window.EmariohRuntime.resolveUrl(passPath)
                        : passPath;
                } else {
                    summaryDownloadPdfBtn.href = "#";
                }
            }

            syncCoordCardUI(viewButton);

            if (summaryModal) {
                summaryModal.show();
            }
            return;
        }

        const cancelButton = event.target.closest("[data-booking-cancel]");

        if (!cancelButton) {
            return;
        }

        pendingCancellation = {
            bookingId: Number.parseInt(cancelButton.dataset.bookingId || "0", 10),
            bookingReference: cancelButton.dataset.bookingReference || "",
            buttonLabel: cancelButton.textContent.trim() || "Cancel Request"
        };

        const isApprovedBooking = pendingCancellation.buttonLabel.toLowerCase().includes("booking");

        if (modalTitle) {
            modalTitle.textContent = isApprovedBooking ? "Cancel Booking" : "Cancel Request";
        }

        if (modalText) {
            modalText.textContent = isApprovedBooking
                ? "Cancel this booking? It will move to the Cancelled tab and you can submit a new booking again."
                : "Cancel this request? It will move to the Cancelled tab and you can submit a new booking again.";
        }

        confirmButton.textContent = isApprovedBooking ? "Yes, Cancel Booking" : "Yes, Cancel Request";

        if (cancelModal) {
            cancelModal.show();
            return;
        }

        if (window.confirm(modalText?.textContent || "Cancel this request?")) {
            submitBookingCancellation(pendingCancellation, confirmButton);
        }
    });

    confirmButton.addEventListener("click", async () => {
        if (!pendingCancellation) {
            return;
        }

        await submitBookingCancellation(pendingCancellation, confirmButton);
    });

    coordDateSlots?.addEventListener("click", (event) => {
        const slotBtn = event.target.closest("[data-coord-resched-slot]");
        if (!slotBtn) return;
        const chosenIso = String(slotBtn.dataset.coordReschedSlot || "").trim();
        if (!chosenIso) return;
        renderCoordSlotButtons(loadedCoordSlots, chosenIso);
    });

    coordForm?.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (!activeViewButton || !coordSaveBtn || coordSaveBtn.disabled) {
            return;
        }

        const bookingId = Number.parseInt(coordBookingIdInput?.value || activeViewButton.dataset.bookingId || "0", 10);
        const coordinationDate = String(coordDateInput?.value || "").trim();
        const coordinationTime = String(coordTimeInput?.value || "").trim();

        if (!bookingId) {
            setCoordFeedback("Invalid booking reference.", "error");
            return;
        }
        if (!coordinationDate) {
            setCoordFeedback("Please choose one of the available office visit dates.", "error");
            coordDateSlots?.scrollIntoView({ behavior: "smooth", block: "center" });
            return;
        }
        if (!coordinationTime) {
            setCoordFeedback("Please choose your preferred office visit time.", "error");
            coordTimeInput?.focus();
            return;
        }

        const originalHtml = coordSaveBtn.innerHTML;
        coordSaveBtn.disabled = true;
        coordSaveBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Saving...`;
        setCoordFeedback("");

        try {
            const payload = await postBookingAction("api/bookings/save-coordination.php", {
                booking_id: bookingId,
                coordination_date: coordinationDate,
                coordination_time: coordinationTime
            });

            activeViewButton.dataset.coordinationDate = payload.coordination_date || coordinationDate;
            activeViewButton.dataset.coordinationTime = payload.coordination_time || coordinationTime;
            activeViewButton.dataset.coordinationLabel = payload.coordination_label || `${coordinationDate} | ${coordinationTime}`;

            updateBookingRowCoordPill(activeViewButton, activeViewButton.dataset.coordinationLabel);
            syncCoordCardUI(activeViewButton);
            setCoordFeedback(payload.message || "Office visit schedule saved.", "success");
        } catch (error) {
            setCoordFeedback(
                error?.message || "Could not save your office visit schedule. Please try again.",
                "error"
            );
        } finally {
            coordSaveBtn.disabled = false;
            coordSaveBtn.innerHTML = originalHtml;
        }
    });

    modalElement?.addEventListener("hidden.bs.modal", () => {
        pendingCancellation = null;
        confirmButton.disabled = false;
        confirmButton.textContent = "Yes, Cancel Request";
    });
});

async function submitBookingCancellation(cancellation, confirmButton) {
    if (!cancellation?.bookingId) {
        renderBookingActionAlert("Booking reference is invalid.", "danger");
        return;
    }

    confirmButton.disabled = true;
    confirmButton.textContent = "Cancelling...";

    try {
        await postBookingAction("api/bookings/update-status.php", {
            booking_id: cancellation.bookingId,
            status: "cancelled"
        });

        syncCancelledPortalBooking(cancellation.bookingReference);
        window.location.assign("client-my-bookings.php?status=cancelled");
    } catch (error) {
        confirmButton.disabled = false;
        confirmButton.textContent = "Try Again";
        renderBookingActionAlert(
            error?.message || "The booking request could not be cancelled right now. Please try again.",
            "danger"
        );
    }
}

async function postBookingAction(url, payload) {
    const resolvedUrl = window.EmariohRuntime?.resolveUrl
        ? window.EmariohRuntime.resolveUrl(url)
        : url;
    const response = await fetch(resolvedUrl, {
        method: "POST",
        headers: {
            Accept: "application/json",
            "Content-Type": "application/json"
        },
        credentials: "same-origin",
        body: JSON.stringify(payload || {})
    });
    const rawText = await response.text();
    let parsedPayload = {};

    try {
        parsedPayload = rawText ? JSON.parse(rawText) : {};
    } catch (error) {
        parsedPayload = {};
    }

    if (!response.ok || parsedPayload.ok === false) {
        throw new Error(parsedPayload.message || "Request failed.");
    }

    return parsedPayload;
}

function renderBookingActionAlert(message, tone = "danger") {
    const bookingSection = document.getElementById("bookingRequestsSection");

    if (!bookingSection) {
        return;
    }

    let alertElement = document.getElementById("bookingActionAlert");

    if (!alertElement) {
        alertElement = document.createElement("div");
        alertElement.id = "bookingActionAlert";
        bookingSection.insertBefore(alertElement, bookingSection.children[1] || null);
    }

    alertElement.className = `alert alert-${tone} mb-4`;
    alertElement.textContent = message || "";
}

function syncCancelledPortalBooking(reference) {
    try {
        const storageKey = "emariohClientPortalState";
        const currentState = JSON.parse(window.localStorage.getItem(storageKey) || "{}");
        const bookingRequest = currentState?.bookingRequest;

        if (!bookingRequest || (reference && bookingRequest.reference && bookingRequest.reference !== reference)) {
            return;
        }

        const nextState = {
            ...currentState,
            bookingRequest: {
                ...bookingRequest,
                status: "cancelled",
                cancelledAt: new Date().toISOString()
            }
        };

        delete nextState.billingDetails;
        window.localStorage.setItem(storageKey, JSON.stringify(nextState));
    } catch (error) {
        return;
    }
}
