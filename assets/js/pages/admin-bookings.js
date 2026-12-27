document.addEventListener("DOMContentLoaded", () => {
    const bookingQueueCard = document.querySelector(".surface-card--booking-queue");
    const bookingDetailsModalElement = document.getElementById("bookingDetailsModal");
    const bookingDetailsModal = bookingDetailsModalElement && window.bootstrap?.Modal
        ? window.bootstrap.Modal.getOrCreateInstance(bookingDetailsModalElement)
        : null;
    const adminActionButtons = document.querySelectorAll("[data-booking-admin-action]");
    const messageActionButtons = bookingQueueCard?.querySelectorAll("[data-booking-message-action]") || [];
    const confirmModalElement = document.getElementById("bookingActionConfirmModal");
    const confirmModalLabel = document.getElementById("bookingActionConfirmModalLabel");
    const confirmModalText = document.getElementById("bookingActionConfirmModalText");
    const confirmActionButton = document.getElementById("bookingActionConfirmButton");
    const confirmModal = confirmModalElement && window.bootstrap?.Modal
        ? window.bootstrap.Modal.getOrCreateInstance(confirmModalElement)
        : null;
    let pendingBookingAction = null;

    if (!bookingQueueCard) {
        return;
    }

    const getBookingActionMeta = (nextStatus, bookingReference) => {
        if (nextStatus === "approved") {
            return {
                title: "Approve Booking?",
                message: `Approve ${bookingReference}? This will confirm the reserved date.`,
                confirmLabel: "Approve Booking",
                loadingLabel: "Approving...",
                buttonClass: "action-btn--primary"
            };
        }

        if (nextStatus === "completed") {
            return {
                title: "Complete Event?",
                message: `Mark ${bookingReference} as completed? This archives the event and updates the client portal.`,
                confirmLabel: "Mark as Completed",
                loadingLabel: "Completing...",
                buttonClass: "action-btn--primary"
            };
        }

        return {
            title: "Reject Booking?",
            message: `Reject ${bookingReference}? This will close the booking request.`,
            confirmLabel: "Reject Booking",
            loadingLabel: "Rejecting...",
            buttonClass: "action-btn--danger"
        };
    };

    const getBookingMessageMeta = (templateKey, bookingReference) => {
        if (templateKey === "final_event_reminder") {
            return {
                message: `Send the final event reminder for ${bookingReference} to the client now?`,
                loadingLabel: "Sending..."
            };
        }

        return {
            message: `Send a booking message for ${bookingReference} now?`,
            loadingLabel: "Sending..."
        };
    };

    const resetConfirmActionButton = () => {
        if (!confirmActionButton) {
            return;
        }

        confirmActionButton.disabled = false;
        confirmActionButton.textContent = "Confirm";
        confirmActionButton.classList.remove("action-btn--danger");
        confirmActionButton.classList.add("action-btn--primary");
    };

    const resetPendingBookingAction = () => {
        pendingBookingAction = null;
        resetConfirmActionButton();

        if (confirmModalLabel) {
            confirmModalLabel.textContent = "Confirm Booking Update";
        }

        if (confirmModalText) {
            confirmModalText.textContent = "Confirm this booking action?";
        }
    };

    const submitBookingAdminAction = async () => {
        if (!pendingBookingAction) {
            return;
        }

        const {
            actionButton,
            originalHtml,
            bookingId,
            nextStatus,
            confirmLabel,
            loadingLabel
        } = pendingBookingAction;

        if (!(actionButton instanceof HTMLElement)) {
            return;
        }

        if (actionButton.disabled) {
            return;
        }

        if (!bookingId) {
            return;
        }

        actionButton.disabled = true;
        actionButton.textContent = loadingLabel;

        if (confirmActionButton) {
            confirmActionButton.disabled = true;
            confirmActionButton.textContent = loadingLabel;
        }

        try {
            await postBookingAdminAction("api/bookings/update-status.php", {
                booking_id: bookingId,
                status: nextStatus
            });

            const bookingBadges = document.querySelectorAll(".admin-booking-nav-badge");
            bookingBadges.forEach((badge) => {
                const currentCount = Math.max(0, (parseInt(badge.textContent, 10) || 1) - 1);
                if (currentCount <= 0) {
                    badge.remove();
                } else {
                    badge.textContent = String(Math.min(currentCount, 99));
                    badge.setAttribute("aria-label", `${currentCount} pending bookings`);
                }
            });

            window.location.assign("admin-bookings.php");
        } catch (error) {
            actionButton.disabled = false;
            if (originalHtml) {
                actionButton.innerHTML = originalHtml;
            } else {
                actionButton.textContent = nextStatus === "approved" ? "Approve" : "Reject";
            }

            if (confirmActionButton) {
                confirmActionButton.disabled = false;
                confirmActionButton.textContent = confirmLabel;
            }

            renderAdminBookingAlert(
                error?.message || "The booking status could not be updated right now. Please try again.",
                "danger"
            );
        }
    };

    const openBookingActionConfirm = (actionButton) => {
        if (!(actionButton instanceof HTMLElement) || actionButton.disabled) {
            return;
        }

        const nextStatus = String(actionButton.dataset.bookingAdminAction || "").trim().toLowerCase();
        const bookingId = Number.parseInt(actionButton.dataset.bookingId || "0", 10);
        const bookingReference = actionButton.dataset.bookingReference || "this booking";
        const actionMeta = getBookingActionMeta(nextStatus, bookingReference);

        if (!bookingId) {
            return;
        }

        const isInsideDetailsModal = Boolean(actionButton.closest("#bookingDetailsModal"));

        pendingBookingAction = {
            actionButton,
            originalHtml: actionButton.innerHTML,
            bookingId,
            nextStatus,
            confirmLabel: actionMeta.confirmLabel,
            loadingLabel: actionMeta.loadingLabel
        };

        if (!confirmModal || !confirmActionButton || !confirmModalLabel || !confirmModalText) {
            const shouldProceed = window.confirm(actionMeta.message);

            if (!shouldProceed) {
                resetPendingBookingAction();
                return;
            }

            void submitBookingAdminAction();
            return;
        }

        confirmModalLabel.textContent = actionMeta.title;
        confirmModalText.textContent = actionMeta.message;
        confirmActionButton.disabled = false;
        confirmActionButton.textContent = actionMeta.confirmLabel;
        confirmActionButton.classList.remove("action-btn--danger", "action-btn--primary");
        confirmActionButton.classList.add(actionMeta.buttonClass);

        if (isInsideDetailsModal && bookingDetailsModal) {
            bookingDetailsModal.hide();
        }

        confirmModal.show();
    };

    adminActionButtons.forEach((actionButton) => {
        actionButton.addEventListener("click", (event) => {
            event.preventDefault();
            openBookingActionConfirm(actionButton);
        });
    });

    messageActionButtons.forEach((actionButton) => {
        actionButton.addEventListener("click", async (event) => {
            event.preventDefault();

            if (!(actionButton instanceof HTMLElement) || actionButton.disabled) {
                return;
            }

            const templateKey = String(actionButton.dataset.bookingMessageAction || "").trim().toLowerCase();
            const bookingId = Number.parseInt(actionButton.dataset.bookingId || "0", 10);
            const bookingReference = actionButton.dataset.bookingReference || "this booking";
            const actionMeta = getBookingMessageMeta(templateKey, bookingReference);
            const defaultLabel = actionButton.textContent;

            if (!bookingId || !templateKey) {
                return;
            }

            if (!window.confirm(actionMeta.message)) {
                return;
            }

            actionButton.disabled = true;
            actionButton.textContent = actionMeta.loadingLabel;

            try {
                const payload = await postBookingAdminAction("api/messages/send-booking-sms.php", {
                    booking_id: bookingId,
                    template_key: templateKey
                });

                renderAdminBookingAlert(
                    payload?.message || "Client reminder sent successfully.",
                    "success"
                );
            } catch (error) {
                renderAdminBookingAlert(
                    error?.message || "The booking reminder could not be sent right now. Please try again.",
                    "danger"
                );
            } finally {
                actionButton.disabled = false;
                actionButton.textContent = defaultLabel || "Final Reminder";
            }
        });
    });

    confirmActionButton?.addEventListener("click", () => {
        void submitBookingAdminAction();
    });

    confirmModalElement?.addEventListener("hidden.bs.modal", () => {
        resetPendingBookingAction();
    });

    /* =========================================================
       Event Add-ons Management (Admin Booking Details Modal)
       ========================================================= */
    const addonsCard = document.getElementById("bookingDetailsAddonsCard");
    const addonsBadge = document.getElementById("bookingDetailsAddonsBadge");
    const addonToggleFormBtn = document.getElementById("adminAddonToggleFormBtn");
    const addonsList = document.getElementById("bookingDetailsAddonsList");
    const addonsTotals = document.getElementById("bookingDetailsAddonsTotals");
    const addonsTotalVal = document.getElementById("bookingDetailsAddonsTotalValue");
    const contractTotalVal = document.getElementById("bookingDetailsContractTotalValue");
    const balanceTotalVal = document.getElementById("bookingDetailsBalanceValue");
    const addonsForm = document.getElementById("bookingAddonsForm");
    const addonRowsContainer = document.getElementById("adminAddonRowsContainer");
    const addonRowTemplate = document.getElementById("adminAddonRowTemplate");
    const addonAddRowBtn = document.getElementById("adminAddonAddRowBtn");
    const addonDraftSubtotalEl = document.getElementById("adminAddonDraftSubtotal");
    const addonSubmitBtn = document.getElementById("adminAddonSubmitBtn");
    const addonsFeedback = document.getElementById("bookingAddonsFeedback");
    const addonDeleteModalEl = document.getElementById("addonDeleteConfirmModal");
    const addonDeleteModalText = document.getElementById("addonDeleteConfirmModalText");
    const addonDeleteConfirmBtn = document.getElementById("addonDeleteConfirmButton");
    const addonDeleteModal = addonDeleteModalEl && window.bootstrap?.Modal
        ? window.bootstrap.Modal.getOrCreateInstance(addonDeleteModalEl)
        : null;
    let activeAddonsRow = null;
    let isAddonsFormOpen = false;
    let pendingAddonDelete = null;

    const syncAddonDraftRowsMeta = () => {
        if (!addonRowsContainer) return;
        const rows = Array.from(addonRowsContainer.querySelectorAll("[data-addon-draft-row]"));
        const multiple = rows.length > 1;
        let draftSubtotal = 0;

        rows.forEach((rowEl, index) => {
            const bar = rowEl.querySelector("[data-addon-row-bar]");
            const num = rowEl.querySelector("[data-addon-row-num]");
            if (bar) bar.hidden = !multiple;
            if (num) num.textContent = `Item #${index + 1}`;

            const qty = Math.max(1, Number.parseInt(rowEl.querySelector('[data-draft-field="quantity"]')?.value || "1", 10) || 1);
            const price = Number.parseFloat(rowEl.querySelector('[data-draft-field="unit_price"]')?.value || "0");
            if (Number.isFinite(price) && price > 0) {
                draftSubtotal += qty * price;
            }
        });

        if (addonDraftSubtotalEl) {
            addonDraftSubtotalEl.hidden = draftSubtotal <= 0.009;
            if (draftSubtotal > 0.009) {
                addonDraftSubtotalEl.textContent = `New Add-ons Subtotal: ${formatPeso(draftSubtotal)}`;
            }
        }

        if (addonSubmitBtn && !addonSubmitBtn.disabled) {
            const labelSpan = addonSubmitBtn.querySelector("span");
            if (labelSpan) {
                labelSpan.textContent = multiple ? `Add ${rows.length} Items to Booking` : "Add to Booking";
            }
        }
    };

    const appendAddonDraftRow = (focusNew = false) => {
        if (!addonRowsContainer || !addonRowTemplate) return;
        const fragment = addonRowTemplate.content.cloneNode(true);
        addonRowsContainer.appendChild(fragment);
        syncAddonDraftRowsMeta();
        if (focusNew) {
            const rows = addonRowsContainer.querySelectorAll("[data-addon-draft-row]");
            const lastRow = rows[rows.length - 1];
            lastRow?.querySelector('[data-draft-field="addon_key"]')?.focus();
        }
    };

    const resetAddonDraftRows = () => {
        if (!addonRowsContainer) return;
        addonRowsContainer.innerHTML = "";
        appendAddonDraftRow(false);
    };

    const escapeAddonHtml = (value) => String(value ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");

    const formatPeso = (amount) => {
        const num = Number.parseFloat(String(amount || "0"));
        const safe = Number.isFinite(num) && num > 0 ? num : 0;
        return `PHP ${safe.toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    };

    const setAddonsFeedback = (message = "", tone = "") => {
        if (!addonsFeedback) return;
        addonsFeedback.textContent = message;
        addonsFeedback.classList.remove("is-success", "is-error");
        if (tone === "success") addonsFeedback.classList.add("is-success");
        if (tone === "error") addonsFeedback.classList.add("is-error");
        addonsFeedback.hidden = !message;
    };

    const parseRowAddons = (row) => {
        try {
            const parsed = JSON.parse(row?.dataset?.addons || "[]");
            return Array.isArray(parsed) ? parsed : [];
        } catch (_) {
            return [];
        }
    };

    const isAddonCoveredByPayment = (item, invoiceDue, invoicePaid, invoiceBalance) => {
        if (!item || item.status !== "priced") {
            return false;
        }
        if (item.is_paid || item.paid_at) {
            return true;
        }
        const lineTotal = Number.parseFloat(String(item.line_total ?? "0")) || 0;
        if (lineTotal <= 0.009 || invoicePaid <= 0.009) {
            return false;
        }
        if (invoiceBalance <= 0.009) {
            return true;
        }
        const projectedFull = Math.round((invoiceDue - lineTotal) * 100) / 100;
        return projectedFull + 0.009 < invoicePaid;
    };

    const renderAdminAddonsCard = (row) => {
        activeAddonsRow = row || null;
        if (!addonsCard || !row) return;

        const status = String(row.dataset.bookingStatus || "").trim().toLowerCase();
        const isApproved = status === "approved";
        const addons = parseRowAddons(row);
        const addonsTotal = Number.parseFloat(row.dataset.addonsTotal || "0") || 0;
        const invoiceDue = Number.parseFloat(row.dataset.invoiceDue || "0") || 0;
        const invoicePaid = Number.parseFloat(row.dataset.invoicePaid || "0") || 0;
        const invoiceBalance = Number.parseFloat(row.dataset.invoiceBalance || "0") || 0;

        // Show card on approved bookings (interactive) OR on any status if add-ons exist (read-only)
        addonsCard.hidden = !isApproved && addons.length === 0;
        if (addonsCard.hidden) return;

        const pendingCount = addons.filter((item) => item.status !== "priced").length;
        if (addonsBadge) {
            addonsBadge.classList.remove("bkd-addons-badge--pending", "bkd-addons-badge--priced");
            if (addons.length === 0) {
                addonsBadge.textContent = "No Add-ons Yet";
            } else if (pendingCount > 0) {
                addonsBadge.textContent = `${pendingCount} Pending Pricing`;
                addonsBadge.classList.add("bkd-addons-badge--pending");
            } else {
                addonsBadge.textContent = `${addons.length} ${addons.length === 1 ? "Add-on" : "Add-ons"}`;
                addonsBadge.classList.add("bkd-addons-badge--priced");
            }
        }

        if (addonsList) {
            if (addons.length === 0) {
                addonsList.innerHTML = isApproved
                    ? `<p class="bkd-addons-empty">No add-ons yet. Click <strong>Add Add-on</strong> when the client requests extras during their office visit.</p>`
                    : `<p class="bkd-addons-empty">No add-ons recorded for this booking.</p>`;
            } else {
                addonsList.innerHTML = addons.map((item) => {
                    const isPriced = item.status === "priced";
                    const qty = Number(item.quantity || 1);
                    const unitPrice = item.unit_price !== null && item.unit_price !== undefined ? Number(item.unit_price) : "";

                    if (isPriced) {
                        const metaParts = [
                            qty > 1
                                ? `${qty} × ${escapeAddonHtml(item.unit_price_label || formatPeso(unitPrice))}`
                                : `Qty ${qty}`
                        ];
                        if (item.specs_note) {
                            metaParts.push(escapeAddonHtml(item.specs_note));
                        }
                        const canDelete = isApproved && !isAddonCoveredByPayment(item, invoiceDue, invoicePaid, invoiceBalance);
                        const deleteBtn = canDelete
                            ? `<button type="button" class="bkd-addon-icon-btn bkd-addon-icon-btn--danger" data-addon-delete="${item.id}" title="Remove add-on" aria-label="Remove ${escapeAddonHtml(item.item_name)}"><i class="bi bi-trash3"></i></button>`
                            : "";
                        return `
                            <div class="bkd-addon-item bkd-addon-item--priced" data-addon-id="${item.id}">
                                <div class="bkd-addon-item__main">
                                    <div class="bkd-addon-item__title-row">
                                        <strong>${escapeAddonHtml(item.item_name)}</strong>
                                    </div>
                                    <div class="bkd-addon-item__meta">
                                        <span>${metaParts.join(" · ")}</span>
                                    </div>
                                </div>
                                <div class="bkd-addon-item__right">
                                    <strong class="bkd-addon-item__total">${escapeAddonHtml(item.line_total_label || formatPeso(item.line_total))}</strong>
                                    ${deleteBtn}
                                </div>
                            </div>
                        `;
                    }

                    // Pending pricing (requested by client)
                    const priceFormHtml = isApproved
                        ? `
                            <div class="bkd-addon-price-editor" data-addon-price-form="${item.id}">
                                <input type="text" class="bkd-addon-inline-input" data-field="specs" placeholder="Specs / Note (e.g. 15kg)" value="${escapeAddonHtml(item.specs_note || "")}">
                                <input type="number" class="bkd-addon-inline-input bkd-addon-inline-input--qty" data-field="qty" min="1" max="999" value="${qty}" title="Quantity">
                                <input type="number" class="bkd-addon-inline-input bkd-addon-inline-input--price" data-field="price" min="1" step="0.01" placeholder="Price (PHP)">
                                <button type="button" class="action-btn action-btn--primary bkd-addon-inline-btn" data-addon-save-price="${item.id}">Set Price</button>
                                <button type="button" class="bkd-addon-icon-btn bkd-addon-icon-btn--danger" data-addon-delete="${item.id}" title="Remove request" aria-label="Remove ${escapeAddonHtml(item.item_name)}"><i class="bi bi-trash3"></i></button>
                            </div>
                        `
                        : `<span class="bkd-addon-pending-note">Price to be finalized during office visit</span>`;

                    return `
                        <div class="bkd-addon-item bkd-addon-item--pending" data-addon-id="${item.id}">
                            <div class="bkd-addon-item__main">
                                <div class="bkd-addon-item__title-row">
                                    <strong>${escapeAddonHtml(item.item_name)}</strong>
                                    <span class="bkd-addon-tag bkd-addon-tag--pending">Needs Pricing</span>
                                </div>
                                ${priceFormHtml}
                            </div>
                        </div>
                    `;
                }).join("");
            }
        }

        if (addonsTotals) {
            const showTotals = addonsTotal > 0.009;
            addonsTotals.hidden = !showTotals;
            if (showTotals) {
                if (addonsTotalVal) addonsTotalVal.textContent = formatPeso(addonsTotal);
                if (contractTotalVal) contractTotalVal.textContent = formatPeso(invoiceDue);
                if (balanceTotalVal) balanceTotalVal.textContent = formatPeso(invoiceBalance);
            }
        }

        if (addonToggleFormBtn) {
            addonToggleFormBtn.hidden = !isApproved;
            if (isApproved) {
                const btnIcon = addonToggleFormBtn.querySelector("i");
                const btnText = addonToggleFormBtn.querySelector("span");
                if (isAddonsFormOpen) {
                    if (btnIcon) btnIcon.className = "bi bi-x-lg";
                    if (btnText) btnText.textContent = "Cancel";
                } else {
                    if (btnIcon) btnIcon.className = "bi bi-plus-lg";
                    if (btnText) btnText.textContent = addons.length > 0 ? "Add More" : "Add Add-on";
                }
            }
        }

        if (addonsForm) {
            addonsForm.hidden = !isApproved || !isAddonsFormOpen;
        }
    };

    const syncAddonsPayloadToRow = (row, payload) => {
        if (!row || !payload) return;
        row.dataset.addons = JSON.stringify(payload.addons || []);
        row.dataset.addonsTotal = Number(payload.addons_total || 0).toFixed(2);
        if (payload.invoice) {
            row.dataset.invoiceDue = Number(payload.invoice.amount_due || 0).toFixed(2);
            row.dataset.invoicePaid = Number(payload.invoice.amount_paid || 0).toFixed(2);
            row.dataset.invoiceBalance = Number(payload.invoice.balance_due || 0).toFixed(2);
        }
        renderAdminAddonsCard(row);
    };

    window.emariohSyncAdminBookingAddons = (row) => {
        isAddonsFormOpen = false;
        setAddonsFeedback("");
        resetAddonDraftRows();
        renderAdminAddonsCard(row);
    };

    addonToggleFormBtn?.addEventListener("click", () => {
        if (!activeAddonsRow) return;
        isAddonsFormOpen = !isAddonsFormOpen;
        setAddonsFeedback("");
        if (isAddonsFormOpen) {
            resetAddonDraftRows();
        }
        renderAdminAddonsCard(activeAddonsRow);
        if (isAddonsFormOpen) {
            addonRowsContainer?.querySelector('[data-draft-field="addon_key"]')?.focus();
        }
    });

    addonAddRowBtn?.addEventListener("click", () => {
        setAddonsFeedback("");
        appendAddonDraftRow(true);
    });

    addonRowsContainer?.addEventListener("change", (event) => {
        const selectEl = event.target.closest('[data-draft-field="addon_key"]');
        if (selectEl) {
            const rowEl = selectEl.closest("[data-addon-draft-row]");
            const customWrap = rowEl?.querySelector("[data-draft-custom-wrap]");
            const customInput = rowEl?.querySelector('[data-draft-field="item_name"]');
            const isCustom = selectEl.value === "custom";
            selectEl.hidden = isCustom;
            if (customWrap) customWrap.hidden = !isCustom;
            if (isCustom && customInput) {
                customInput.value = "";
                customInput.focus();
            }
        }
        syncAddonDraftRowsMeta();
    });

    addonRowsContainer?.addEventListener("input", () => {
        syncAddonDraftRowsMeta();
    });

    addonRowsContainer?.addEventListener("click", (event) => {
        const resetCustomBtn = event.target.closest("[data-draft-custom-reset]");
        if (resetCustomBtn) {
            const rowEl = resetCustomBtn.closest("[data-addon-draft-row]");
            const selectEl = rowEl?.querySelector('[data-draft-field="addon_key"]');
            const customWrap = rowEl?.querySelector("[data-draft-custom-wrap]");
            const customInput = rowEl?.querySelector('[data-draft-field="item_name"]');
            if (customWrap) customWrap.hidden = true;
            if (customInput) customInput.value = "";
            if (selectEl) {
                selectEl.value = "";
                selectEl.hidden = false;
                selectEl.focus();
            }
            syncAddonDraftRowsMeta();
            return;
        }

        const removeBtn = event.target.closest("[data-addon-row-remove]");
        if (!removeBtn) return;
        const rowEl = removeBtn.closest("[data-addon-draft-row]");
        const totalRows = addonRowsContainer.querySelectorAll("[data-addon-draft-row]").length;
        if (rowEl && totalRows > 1) {
            rowEl.remove();
            syncAddonDraftRowsMeta();
        }
    });

    addonsForm?.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (!activeAddonsRow || !addonSubmitBtn || addonSubmitBtn.disabled) return;

        const bookingId = Number.parseInt(activeAddonsRow.dataset.bookingId || "0", 10);
        const draftRows = Array.from(addonRowsContainer?.querySelectorAll("[data-addon-draft-row]") || []);
        const items = [];

        for (let i = 0; i < draftRows.length; i++) {
            const rowEl = draftRows[i];
            const rowNum = i + 1;
            const selectEl = rowEl.querySelector('[data-draft-field="addon_key"]');
            const customEl = rowEl.querySelector('[data-draft-field="item_name"]');
            const specsEl = rowEl.querySelector('[data-draft-field="specs_note"]');
            const qtyEl = rowEl.querySelector('[data-draft-field="quantity"]');
            const priceEl = rowEl.querySelector('[data-draft-field="unit_price"]');

            const addonKey = String(selectEl?.value || "").trim();
            const customName = String(customEl?.value || "").trim();
            const specsNote = String(specsEl?.value || "").trim();
            const quantity = Number.parseInt(qtyEl?.value || "1", 10) || 1;
            const unitPrice = String(priceEl?.value || "").trim();

            if (!addonKey) {
                setAddonsFeedback(
                    draftRows.length > 1
                        ? `Item #${rowNum}: Please select an add-on item.`
                        : "Please select an add-on item first.",
                    "error"
                );
                selectEl?.focus();
                return;
            }
            if (addonKey === "custom" && !customName) {
                setAddonsFeedback(
                    draftRows.length > 1
                        ? `Item #${rowNum}: Please enter the custom add-on name.`
                        : "Please enter the custom add-on name.",
                    "error"
                );
                customEl?.focus();
                return;
            }
            if (!unitPrice || Number.parseFloat(unitPrice) <= 0) {
                setAddonsFeedback(
                    draftRows.length > 1
                        ? `Item #${rowNum}: Please enter a valid agreed price.`
                        : "Please enter a valid agreed price.",
                    "error"
                );
                priceEl?.focus();
                return;
            }

            items.push({
                addon_key: addonKey,
                item_name: customName,
                specs_note: specsNote,
                quantity,
                unit_price: unitPrice
            });
        }

        if (!items.length) {
            setAddonsFeedback("Please enter at least one add-on item.", "error");
            return;
        }

        addonSubmitBtn.disabled = true;
        addonSubmitBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span><span>Saving...</span>`;
        setAddonsFeedback("");

        try {
            const payload = await postBookingAdminAction("api/bookings/manage-addons.php", {
                action: "add",
                booking_id: bookingId,
                items
            });

            isAddonsFormOpen = false;
            syncAddonsPayloadToRow(activeAddonsRow, payload);
            resetAddonDraftRows();
            setAddonsFeedback(payload.message || "Add-ons saved and invoice updated.", "success");
        } catch (error) {
            setAddonsFeedback(error?.message || "Could not save add-ons right now.", "error");
        } finally {
            addonSubmitBtn.disabled = false;
            addonSubmitBtn.innerHTML = `<i class="bi bi-check2-circle" aria-hidden="true"></i><span>Add to Booking</span>`;
            syncAddonDraftRowsMeta();
        }
    });

    addonsList?.addEventListener("click", async (event) => {
        if (!activeAddonsRow) return;
        const bookingId = Number.parseInt(activeAddonsRow.dataset.bookingId || "0", 10);

        const savePriceBtn = event.target.closest("[data-addon-save-price]");
        if (savePriceBtn && !savePriceBtn.disabled) {
            const addonId = Number.parseInt(savePriceBtn.dataset.addonSavePrice || "0", 10);
            const editor = savePriceBtn.closest("[data-addon-price-form]");
            const specs = String(editor?.querySelector('[data-field="specs"]')?.value || "").trim();
            const qty = Number.parseInt(editor?.querySelector('[data-field="qty"]')?.value || "1", 10) || 1;
            const priceEl = editor?.querySelector('[data-field="price"]');
            const price = String(priceEl?.value || "").trim();

            if (!price || Number.parseFloat(price) <= 0) {
                setAddonsFeedback("Please enter a valid price greater than 0.", "error");
                priceEl?.focus();
                return;
            }

            const origText = savePriceBtn.textContent;
            savePriceBtn.disabled = true;
            savePriceBtn.textContent = "Saving...";
            setAddonsFeedback("");

            try {
                const payload = await postBookingAdminAction("api/bookings/manage-addons.php", {
                    action: "price",
                    booking_id: bookingId,
                    addon_id: addonId,
                    specs_note: specs,
                    quantity: qty,
                    unit_price: price
                });
                syncAddonsPayloadToRow(activeAddonsRow, payload);
                setAddonsFeedback(payload.message || "Price finalized and invoice updated.", "success");
            } catch (error) {
                setAddonsFeedback(error?.message || "Could not update add-on price.", "error");
                savePriceBtn.disabled = false;
                savePriceBtn.textContent = origText;
            }
            return;
        }

        const deleteBtn = event.target.closest("[data-addon-delete]");
        if (deleteBtn && !deleteBtn.disabled) {
            const addonId = Number.parseInt(deleteBtn.dataset.addonDelete || "0", 10);
            if (!addonId) return;

            const itemCard = deleteBtn.closest("[data-addon-id]");
            const itemName = itemCard?.querySelector(".bkd-addon-item__title-row strong")?.textContent?.trim() || "this add-on";

            pendingAddonDelete = {
                bookingId,
                addonId,
                itemName,
                triggerButton: deleteBtn,
                row: activeAddonsRow
            };

            if (addonDeleteModalText) {
                addonDeleteModalText.textContent = `Remove "${itemName}" from this booking? The contract total and remaining balance will automatically update.`;
            }
            if (addonDeleteConfirmBtn) {
                addonDeleteConfirmBtn.disabled = false;
                addonDeleteConfirmBtn.innerHTML = `<i class="bi bi-trash3 me-1" aria-hidden="true"></i><span>Remove Add-on</span>`;
            }

            if (addonDeleteModal) {
                addonDeleteModal.show();
            }
        }
    });

    addonDeleteConfirmBtn?.addEventListener("click", async () => {
        if (!pendingAddonDelete || addonDeleteConfirmBtn.disabled) return;

        const { bookingId, addonId, triggerButton, row } = pendingAddonDelete;
        addonDeleteConfirmBtn.disabled = true;
        addonDeleteConfirmBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span><span>Removing...</span>`;
        if (triggerButton) triggerButton.disabled = true;
        setAddonsFeedback("");

        try {
            const payload = await postBookingAdminAction("api/bookings/manage-addons.php", {
                action: "delete",
                booking_id: bookingId,
                addon_id: addonId
            });
            addonDeleteModal?.hide();
            syncAddonsPayloadToRow(row || activeAddonsRow, payload);
            setAddonsFeedback(payload.message || "Add-on removed and invoice updated.", "success");
        } catch (error) {
            addonDeleteModal?.hide();
            setAddonsFeedback(error?.message || "Could not remove add-on.", "error");
            if (triggerButton) triggerButton.disabled = false;
        } finally {
            pendingAddonDelete = null;
            addonDeleteConfirmBtn.disabled = false;
            addonDeleteConfirmBtn.innerHTML = `<i class="bi bi-trash3 me-1" aria-hidden="true"></i><span>Remove Add-on</span>`;
        }
    });

    addonDeleteModalEl?.addEventListener("hidden.bs.modal", () => {
        pendingAddonDelete = null;
    });

    addonDeleteModalEl?.addEventListener("click", (event) => {
        if (event.target === addonDeleteModalEl) {
            addonDeleteModal?.hide();
        }
    });
});

async function postBookingAdminAction(url, payload) {
    const response = await fetch(url, {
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

function renderAdminBookingAlert(message, tone = "danger") {
    const bookingQueueCard = document.querySelector(".surface-card--booking-queue");

    if (!bookingQueueCard) {
        return;
    }

    let alertElement = document.getElementById("bookingManagementAlert");

    if (!alertElement) {
        alertElement = document.createElement("div");
        alertElement.id = "bookingManagementAlert";
        bookingQueueCard.insertBefore(alertElement, bookingQueueCard.firstElementChild || null);
    }

    alertElement.className = `alert alert-${tone} mb-4`;
    alertElement.textContent = message || "";
}
