document.addEventListener("DOMContentLoaded", () => {
    const inboxList = document.getElementById("adminMessageInboxList");
    const emptyState = document.getElementById("adminMessagesEmpty");
    const emptyStateTitle = emptyState?.querySelector("h3") || null;
    const emptyStateCopy = emptyState?.querySelector("p") || null;
    const filterButtons = Array.from(document.querySelectorAll("[data-inq-filter]"));
    const searchInput = document.getElementById("adminInquirySearchInput");
    const markAllReadBtn = document.getElementById("adminInquiryMarkAllReadBtn");
    const bulkBar = document.getElementById("adminInquiryBulkBar");
    const selectAllCheckbox = document.getElementById("adminInquirySelectAll");
    const selectedLabel = document.getElementById("adminInquirySelectedLabel");
    const bulkDeleteBtn = document.getElementById("adminInquiryBulkDeleteBtn");
    const bulkDeleteLabel = document.getElementById("adminInquiryBulkDeleteLabel");

    const detailAvatar = document.getElementById("adminMessageDetailAvatar");
    const detailStatusPill = document.getElementById("adminMessageDetailStatusPill");
    const detailTitle = document.getElementById("adminMessageDetailTitle");
    const detailContact = document.getElementById("adminMessageDetailContact");
    const detailList = document.getElementById("adminMessageDetailList");
    const detailMeta = document.getElementById("adminMessageDetailMeta");
    const topbarStatus = document.getElementById("adminMessagesTopbarStatus");
    const inboxCount = document.getElementById("adminMessagesInboxCount");
    const copyEmailButton = document.getElementById("adminMessageCopyEmailButton");
    const emailLink = document.getElementById("adminMessageEmailLink");
    const deleteButton = document.getElementById("adminMessageDeleteButton");
    const modalElement = document.getElementById("adminInquiryModal");
    const deleteModalElement = document.getElementById("adminInquiryDeleteModal");
    const deleteModalTitle = document.getElementById("adminInquiryDeleteModalLabel");
    const deleteModalText = document.getElementById("adminInquiryDeleteModalText");
    const deleteConfirmButton = document.getElementById("adminInquiryDeleteConfirmButton");
    const inquiryModal = modalElement && window.bootstrap ? new window.bootstrap.Modal(modalElement) : null;
    const deleteConfirmModal = deleteModalElement && window.bootstrap ? new window.bootstrap.Modal(deleteModalElement) : null;

    const LIST_ENDPOINT = "api/inquiries/list.php";
    const MARK_READ_ENDPOINT = "api/inquiries/mark-read.php";
    const DELETE_ENDPOINT = "api/inquiries/delete.php";

    const STATUS_META = {
        unread: { label: "Unread", badgeClass: "message-badge--unread" },
        read: { label: "Read", badgeClass: "message-badge--read" }
    };

    let messages = [];
    let selectedMessageId = "";
    let activeFilter = "all";
    let searchQuery = "";
    let checkedIds = new Set();
    let pendingDeleteIds = [];
    let isDeletingMessage = false;
    let isLoading = false;
    let lastErrorMessage = "";
    let copyResetTimer = null;

    function escapeHtml(value = "") {
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#39;");
    }

    function getInitials(name = "") {
        const cleaned = String(name || "").trim();
        if (!cleaned) return "IN";
        const parts = cleaned.split(/\s+/).filter(Boolean);
        if (parts.length >= 2) {
            return (parts[0][0] + parts[1][0]).toUpperCase();
        }
        return cleaned.slice(0, 2).toUpperCase();
    }

    async function requestJson(url, options = {}) {
        const requestOptions = Object.assign({
            credentials: "same-origin",
            headers: { Accept: "application/json" }
        }, options || {});
        const response = await fetch(url, requestOptions);
        const rawText = await response.text();
        let payload = {};

        try {
            payload = rawText ? JSON.parse(rawText) : {};
        } catch (_) {
            payload = {};
        }

        if (!response.ok || payload.ok === false) {
            throw new Error(payload.message || "The inquiry inbox could not be updated right now.");
        }

        return payload;
    }

    function normalizeStatus(status) {
        return status === "unread" || status === "new" ? "unread" : "read";
    }

    function getStatusMeta(status) {
        return STATUS_META[normalizeStatus(status)] || STATUS_META.read;
    }

    function formatDateTime(isoString) {
        const parsedDate = new Date(isoString);
        if (Number.isNaN(parsedDate.getTime())) return "";
        return parsedDate.toLocaleString("en-PH", {
            month: "short",
            day: "numeric",
            year: "numeric",
            hour: "numeric",
            minute: "2-digit"
        });
    }

    function formatRelativeLabel(isoString) {
        const parsedDate = new Date(isoString);
        if (Number.isNaN(parsedDate.getTime())) return "";
        const today = new Date();
        const todayStart = new Date(today.getFullYear(), today.getMonth(), today.getDate());
        const targetStart = new Date(parsedDate.getFullYear(), parsedDate.getMonth(), parsedDate.getDate());
        const diffDays = Math.round((todayStart.getTime() - targetStart.getTime()) / 86400000);

        if (diffDays <= 0) return "Today";
        if (diffDays === 1) return "Yesterday";

        return parsedDate.toLocaleDateString("en-PH", {
            month: "short",
            day: "numeric"
        });
    }

    function formatCountLabel(total) {
        return `${total} ${total === 1 ? "inquiry" : "inquiries"}`;
    }

    function formatTopbarSummary(unreadTotal, total) {
        if (!total) return "";
        if (!unreadTotal) return `${total} ${total === 1 ? "inquiry" : "inquiries"} in inbox`;
        return `${unreadTotal} unread ${unreadTotal === 1 ? "inquiry" : "inquiries"} to review`;
    }

    function buildMailtoHref(message) {
        const email = String(message?.email || "").trim();
        const subject = `Re: ${message?.category || "Website Inquiry"} - Emarioh Catering Services`;
        return `mailto:${email}?subject=${encodeURIComponent(subject)}`;
    }

    function getFilteredMessages() {
        const q = searchQuery.trim().toLowerCase();
        return messages.filter((msg) => {
            const st = normalizeStatus(msg.status);
            if (activeFilter === "unread" && st !== "unread") return false;
            if (activeFilter === "read" && st !== "read") return false;
            if (q) {
                const hay = `${msg.name || ""} ${msg.email || ""} ${msg.category || ""} ${msg.message || ""} ${msg.reference || ""}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
    }

    function resetCopyEmailFeedback() {
        if (copyResetTimer) {
            window.clearTimeout(copyResetTimer);
            copyResetTimer = null;
        }
        if (!copyEmailButton) return;
        copyEmailButton.classList.remove("is-copied");
        copyEmailButton.innerHTML = '<i class="bi bi-clipboard" aria-hidden="true"></i><span>Copy Email</span>';
    }

    function setCopyEmailActionState(isDisabled, emailValue = "") {
        if (!copyEmailButton) return;
        resetCopyEmailFeedback();
        copyEmailButton.disabled = isDisabled;
        copyEmailButton.classList.toggle("is-disabled", isDisabled);
        copyEmailButton.dataset.copyEmail = isDisabled ? "" : emailValue;
    }

    async function copyTextToClipboard(text) {
        if (navigator.clipboard && typeof navigator.clipboard.writeText === "function") {
            await navigator.clipboard.writeText(text);
            return;
        }
        const temp = document.createElement("textarea");
        temp.value = text;
        temp.setAttribute("readonly", "");
        temp.style.position = "fixed";
        temp.style.left = "-9999px";
        document.body.appendChild(temp);
        temp.select();
        document.execCommand("copy");
        document.body.removeChild(temp);
    }

    function setEmailActionState(isDisabled, href = "", disabledLabel = "Reply by Email") {
        if (!emailLink) return;
        if (isDisabled) {
            emailLink.removeAttribute("href");
            emailLink.setAttribute("aria-disabled", "true");
            emailLink.classList.add("is-disabled");
            emailLink.innerHTML = `<i class="bi bi-reply-fill" aria-hidden="true"></i><span>${escapeHtml(disabledLabel)}</span>`;
            return;
        }
        emailLink.setAttribute("href", href);
        emailLink.removeAttribute("aria-disabled");
        emailLink.classList.remove("is-disabled");
        emailLink.innerHTML = '<i class="bi bi-reply-fill" aria-hidden="true"></i><span>Reply by Email</span>';
    }

    function setDeleteActionState(isDisabled, label = "Delete") {
        if (!deleteButton) return;
        deleteButton.disabled = isDisabled;
        deleteButton.classList.toggle("is-disabled", isDisabled);
        deleteButton.innerHTML = `<i class="bi bi-trash3" aria-hidden="true"></i><span>${escapeHtml(label)}</span>`;
    }

    function setDeleteConfirmState(isDisabled, label = "Delete Inquiry") {
        if (!deleteConfirmButton) return;
        deleteConfirmButton.disabled = isDisabled;
        deleteConfirmButton.classList.toggle("is-disabled", isDisabled);
        deleteConfirmButton.textContent = label;
    }

    function setEmptyState(title, copy) {
        if (emptyStateTitle) emptyStateTitle.textContent = title;
        if (emptyStateCopy) emptyStateCopy.textContent = copy;
    }

    function getSelectedMessage() {
        return messages.find((message) => String(message.id) === selectedMessageId) || null;
    }

    function updateSidebarInquiryBadges(unreadTotal) {
        const count = Math.max(0, Number.parseInt(String(unreadTotal), 10) || 0);
        const badges = document.querySelectorAll(".admin-inquiry-nav-badge");

        if (count === 0) {
            badges.forEach((badge) => badge.remove());
            return;
        }

        if (badges.length > 0) {
            badges.forEach((badge) => {
                badge.textContent = String(Math.min(count, 99));
                badge.setAttribute("aria-label", `${count} unread inquiries`);
            });
        } else {
            document.querySelectorAll(".admin-inquiry-nav-link").forEach((navLink) => {
                const span = document.createElement("span");
                span.className = "admin-nav-badge admin-inquiry-nav-badge";
                span.setAttribute("aria-label", `${count} unread inquiries`);
                span.textContent = String(Math.min(count, 99));
                navLink.appendChild(span);
            });
        }
    }

    function syncBulkSelectionBar(visibleMessages) {
        // Prune checked IDs that no longer exist
        const validSet = new Set(messages.map((m) => String(m.id)));
        Array.from(checkedIds).forEach((id) => {
            if (!validSet.has(id)) checkedIds.delete(id);
        });

        const visibleIds = visibleMessages.map((m) => String(m.id));
        const checkedVisibleCount = visibleIds.filter((id) => checkedIds.has(id)).length;
        const totalChecked = checkedIds.size;

        if (bulkBar) {
            bulkBar.hidden = messages.length === 0 || isLoading;
        }

        if (selectAllCheckbox) {
            selectAllCheckbox.disabled = visibleIds.length === 0;
            selectAllCheckbox.checked = visibleIds.length > 0 && checkedVisibleCount === visibleIds.length;
            selectAllCheckbox.indeterminate = checkedVisibleCount > 0 && checkedVisibleCount < visibleIds.length;
        }

        if (selectedLabel) {
            selectedLabel.textContent = totalChecked > 0
                ? `${totalChecked} selected`
                : `Select all (${visibleIds.length})`;
        }

        if (bulkDeleteBtn && bulkDeleteLabel) {
            bulkDeleteBtn.hidden = totalChecked === 0;
            bulkDeleteLabel.textContent = totalChecked === 1
                ? "Delete Selected (1)"
                : `Delete Selected (${totalChecked})`;
        }
    }

    function renderSummary() {
        const unreadTotal = messages.filter((m) => normalizeStatus(m.status) === "unread").length;
        const readTotal = messages.length - unreadTotal;

        if (!isLoading) {
            updateSidebarInquiryBadges(unreadTotal);
        }

        const cAll = document.getElementById("inqCountAll");
        const cUnread = document.getElementById("inqCountUnread");
        const cRead = document.getElementById("inqCountRead");
        if (cAll) cAll.textContent = String(messages.length);
        if (cUnread) cUnread.textContent = String(unreadTotal);
        if (cRead) cRead.textContent = String(readTotal);

        if (markAllReadBtn) {
            markAllReadBtn.disabled = unreadTotal === 0 || isLoading;
        }

        if (topbarStatus) {
            let summary = "";
            if (isLoading && !messages.length) {
                summary = "Loading inquiries...";
            } else if (lastErrorMessage && !messages.length) {
                summary = "Inbox unavailable";
            } else {
                summary = formatTopbarSummary(unreadTotal, messages.length);
            }
            topbarStatus.textContent = summary;
            topbarStatus.hidden = summary === "";
        }

        if (inboxCount) {
            inboxCount.textContent = formatCountLabel(messages.length);
        }
    }

    function renderInboxList() {
        if (!inboxList || !emptyState) return;

        if (isLoading && !messages.length) {
            inboxList.hidden = true;
            emptyState.hidden = false;
            setEmptyState("Loading inquiries...", "Please wait while the inbox updates.");
            syncBulkSelectionBar([]);
            return;
        }

        if (lastErrorMessage && !messages.length) {
            inboxList.hidden = true;
            emptyState.hidden = false;
            setEmptyState("Inbox unavailable", lastErrorMessage);
            syncBulkSelectionBar([]);
            return;
        }

        const visibleMessages = getFilteredMessages();
        syncBulkSelectionBar(visibleMessages);

        if (!messages.length) {
            inboxList.hidden = true;
            emptyState.hidden = false;
            setEmptyState("No website inquiries yet", "Messages submitted from the public contact form will appear here.");
            inboxList.innerHTML = "";
            return;
        }

        if (!visibleMessages.length) {
            inboxList.hidden = true;
            emptyState.hidden = false;
            if (searchQuery.trim()) {
                setEmptyState("No matching inquiries", `No inquiries matched "${searchQuery.trim()}".`);
            } else if (activeFilter === "unread") {
                setEmptyState("You're all caught up", "All website inquiries have been read.");
            } else {
                setEmptyState("No read inquiries", "Opened inquiries will appear here.");
            }
            inboxList.innerHTML = "";
            return;
        }

        emptyState.hidden = true;
        inboxList.hidden = false;

        inboxList.innerHTML = visibleMessages.map((message) => {
            const idStr = String(message.id);
            const normalizedStatus = normalizeStatus(message.status);
            const isSelected = idStr === selectedMessageId;
            const isUnread = normalizedStatus === "unread";
            const isChecked = checkedIds.has(idStr);
            const emailLabel = String(message.email || "").trim() || "No email provided";
            const initials = getInitials(message.name);

            return `
                <article class="inq-row ${isSelected ? "is-selected" : ""} ${isUnread ? "is-unread" : "is-read"} ${isChecked ? "is-checked" : ""}" data-message-open="${escapeHtml(idStr)}" tabindex="0" role="group">
                    <label class="inq-row__check" data-inq-check-wrap title="Select inquiry">
                        <input type="checkbox" data-inq-checkbox="${escapeHtml(idStr)}" ${isChecked ? "checked" : ""} aria-label="Select inquiry from ${escapeHtml(message.name)}">
                    </label>
                    <span class="inq-row__avatar" aria-hidden="true">${escapeHtml(initials)}</span>
                    <div class="inq-row__body">
                        <div class="inq-row__top">
                            <span class="inq-row__name">${escapeHtml(message.name)}</span>
                            ${isUnread ? '<span class="inq-unread-dot" aria-hidden="true"></span>' : ""}
                            <span class="inq-row__email">${escapeHtml(emailLabel)}</span>
                        </div>
                        <p class="inq-row__preview">${escapeHtml(message.message)}</p>
                    </div>
                    <div class="inq-row__aside">
                        <span class="inq-row__time">${escapeHtml(formatRelativeLabel(message.submittedAt))}</span>
                        <button type="button" class="notification-delete-button inq-row__delete" data-inq-quick-delete="${escapeHtml(idStr)}" title="Delete inquiry" aria-label="Delete inquiry from ${escapeHtml(message.name)}">
                            <i class="bi bi-trash3" aria-hidden="true"></i>
                        </button>
                    </div>
                </article>
            `;
        }).join("");
    }

    function renderDetailPanel() {
        const message = getSelectedMessage();
        if (!detailTitle || !detailContact || !detailList || !detailMeta) return;

        if (!message) {
            if (detailAvatar) {
                detailAvatar.textContent = "IN";
                detailAvatar.classList.remove("is-unread");
            }
            if (detailStatusPill) {
                detailStatusPill.hidden = true;
            }
            detailTitle.textContent = "No inquiry selected";
            detailContact.textContent = "Choose an inquiry from the inbox to view the customer email and full message.";
            detailMeta.innerHTML = "";
            detailList.innerHTML = '<p class="admin-message-empty-detail">Select an inquiry from the list to see the complete customer message.</p>';
            setCopyEmailActionState(true);
            setEmailActionState(true);
            setDeleteActionState(true);
            return;
        }

        const normalizedStatus = normalizeStatus(message.status);
        const isUnread = normalizedStatus === "unread";
        const statusMeta = getStatusMeta(normalizedStatus);
        const emailValue = String(message.email || "").trim();
        const mobileValue = String(message.mobile || "").trim();
        const categoryValue = String(message.category || "").trim() || "Event Inquiry";
        const refValue = String(message.reference || "").trim();
        const mailtoHref = emailValue ? buildMailtoHref(message) : "";
        const submittedLabel = formatDateTime(message.submittedAt);

        if (detailAvatar) {
            detailAvatar.textContent = getInitials(message.name);
            detailAvatar.classList.toggle("is-unread", isUnread);
        }

        if (detailStatusPill) {
            detailStatusPill.hidden = false;
            detailStatusPill.textContent = statusMeta.label;
            detailStatusPill.className = `inq-modal__status-pill ${isUnread ? "is-unread" : "is-read"}`;
        }

        detailTitle.textContent = message.name;
        if (emailValue) {
            detailContact.innerHTML = `<a class="inq-modal__email-link" href="${escapeHtml(mailtoHref)}"><i class="bi bi-envelope" aria-hidden="true"></i><span>${escapeHtml(emailValue)}</span></a>`;
        } else {
            detailContact.textContent = "No email provided by the client.";
        }

        const metaParts = [];
        if (submittedLabel) {
            metaParts.push(`<span class="inq-modal__meta-item"><i class="bi bi-clock" aria-hidden="true"></i><span>${escapeHtml(submittedLabel)}</span></span>`);
        }
        if (categoryValue) {
            metaParts.push(`<span class="inq-modal__meta-item"><i class="bi bi-tag" aria-hidden="true"></i><span>${escapeHtml(categoryValue)}</span></span>`);
        }
        if (mobileValue) {
            metaParts.push(`<span class="inq-modal__meta-item"><i class="bi bi-telephone" aria-hidden="true"></i><span>${escapeHtml(mobileValue)}</span></span>`);
        }
        if (refValue) {
            metaParts.push(`<span class="inq-modal__ref-pill">${escapeHtml(refValue)}</span>`);
        }
        detailMeta.innerHTML = metaParts.join("");

        detailList.innerHTML = `
            <div class="inq-modal__message-box">
                <p class="inq-modal__message-copy">${escapeHtml(message.message)}</p>
            </div>
        `;

        setCopyEmailActionState(!emailValue, emailValue);
        setEmailActionState(!emailValue, mailtoHref, "No email provided");
        setDeleteActionState(false, "Delete");
    }

    function renderAll() {
        renderSummary();
        renderInboxList();
        renderDetailPanel();
    }

    async function loadMessages() {
        isLoading = true;
        lastErrorMessage = "";
        renderAll();

        try {
            const payload = await requestJson(LIST_ENDPOINT);
            messages = Array.isArray(payload.messages) ? payload.messages : [];
            if (selectedMessageId && !messages.some((m) => String(m.id) === selectedMessageId)) {
                selectedMessageId = "";
            }
        } catch (error) {
            messages = [];
            selectedMessageId = "";
            lastErrorMessage = error instanceof Error
                ? error.message
                : "The inquiry inbox could not be loaded right now.";
        } finally {
            isLoading = false;
            renderAll();
        }
    }

    async function markMessageRead(messageId) {
        try {
            const payload = await requestJson(MARK_READ_ENDPOINT, {
                method: "POST",
                headers: { Accept: "application/json", "Content-Type": "application/json" },
                credentials: "same-origin",
                body: JSON.stringify({ inquiry_id: Number(messageId) })
            });
            const updatedInquiry = payload.inquiry;
            if (updatedInquiry && typeof updatedInquiry === "object") {
                messages = messages.map((m) => String(m.id) === String(updatedInquiry.id) ? updatedInquiry : m);
                renderAll();
            }
        } catch (_) {}
    }

    async function markAllMessagesRead() {
        if (!markAllReadBtn || markAllReadBtn.disabled) return;
        const originalHtml = markAllReadBtn.innerHTML;
        markAllReadBtn.disabled = true;
        markAllReadBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span><span>Marking...</span>`;

        try {
            await requestJson(MARK_READ_ENDPOINT, {
                method: "POST",
                headers: { Accept: "application/json", "Content-Type": "application/json" },
                credentials: "same-origin",
                body: JSON.stringify({ mark_all: true })
            });
            messages = messages.map((m) => Object.assign({}, m, { status: "read" }));
            renderAll();
        } catch (_) {
            renderAll();
        } finally {
            markAllReadBtn.innerHTML = originalHtml;
            renderSummary();
        }
    }

    function resetDeleteConfirmState() {
        pendingDeleteIds = [];
        isDeletingMessage = false;
        setDeleteConfirmState(false, "Delete Inquiry");
    }

    function openDeleteConfirmForIds(ids, customName = "") {
        const cleanIds = ids.map((id) => String(id)).filter(Boolean);
        if (!cleanIds.length || isDeletingMessage) return;

        pendingDeleteIds = cleanIds;
        const isBulk = cleanIds.length > 1;
        setDeleteConfirmState(false, isBulk ? `Delete ${cleanIds.length} Inquiries` : "Delete Inquiry");

        if (deleteModalTitle) {
            deleteModalTitle.textContent = isBulk ? `Delete ${cleanIds.length} Inquiries?` : "Delete Inquiry?";
        }
        if (deleteModalText) {
            deleteModalText.textContent = isBulk
                ? `Delete ${cleanIds.length} selected inquiries? This action cannot be undone.`
                : `Delete this inquiry${customName ? ` from ${customName}` : ""}? This action cannot be undone.`;
        }

        if (deleteConfirmModal) {
            deleteConfirmModal.show();
            return;
        }

        if (window.confirm(deleteModalText?.textContent || "Delete selected inquiries?")) {
            void confirmDeleteMessages();
        } else {
            resetDeleteConfirmState();
        }
    }

    async function confirmDeleteMessages() {
        if (!pendingDeleteIds.length || isDeletingMessage) return;

        const targetIds = pendingDeleteIds.map((id) => Number(id)).filter((id) => id > 0);
        if (!targetIds.length) return;

        isDeletingMessage = true;
        setDeleteActionState(true, "Deleting...");
        setDeleteConfirmState(true, "Deleting...");

        try {
            await requestJson(DELETE_ENDPOINT, {
                method: "POST",
                headers: { Accept: "application/json", "Content-Type": "application/json" },
                credentials: "same-origin",
                body: JSON.stringify(targetIds.length > 1 ? { ids: targetIds } : { inquiry_id: targetIds[0] })
            });

            const removedSet = new Set(targetIds.map(String));
            messages = messages.filter((m) => !removedSet.has(String(m.id)));
            removedSet.forEach((id) => checkedIds.delete(id));
            if (removedSet.has(selectedMessageId)) {
                selectedMessageId = "";
            }

            resetDeleteConfirmState();
            deleteConfirmModal?.hide();
            inquiryModal?.hide();
            renderAll();
        } catch (error) {
            isDeletingMessage = false;
            setDeleteActionState(false);
            setDeleteConfirmState(false, targetIds.length > 1 ? `Delete ${targetIds.length} Inquiries` : "Delete Inquiry");
            window.alert(error instanceof Error ? error.message : "Could not delete the selected inquiries.");
        }
    }

    function openMessage(messageId) {
        selectedMessageId = String(messageId || "");
        const selectedMessage = getSelectedMessage();
        if (!selectedMessage) return;

        if (normalizeStatus(selectedMessage.status) === "unread") {
            messages = messages.map((m) => (
                String(m.id) === selectedMessageId
                    ? Object.assign({}, m, { status: "read", readAt: m.readAt || new Date().toISOString() })
                    : m
            ));
            void markMessageRead(selectedMessageId);
        }

        renderAll();
        inquiryModal?.show();
    }

    filterButtons.forEach((btn) => {
        btn.addEventListener("click", () => {
            activeFilter = btn.dataset.inqFilter || "all";
            filterButtons.forEach((other) => {
                const isActive = other === btn;
                other.classList.toggle("is-active", isActive);
                other.setAttribute("aria-pressed", isActive ? "true" : "false");
            });
            renderInboxList();
        });
    });

    searchInput?.addEventListener("input", () => {
        searchQuery = searchInput.value || "";
        renderInboxList();
    });

    markAllReadBtn?.addEventListener("click", () => {
        void markAllMessagesRead();
    });

    selectAllCheckbox?.addEventListener("change", () => {
        const visibleMessages = getFilteredMessages();
        if (selectAllCheckbox.checked) {
            visibleMessages.forEach((m) => checkedIds.add(String(m.id)));
        } else {
            visibleMessages.forEach((m) => checkedIds.delete(String(m.id)));
        }
        renderInboxList();
    });

    bulkDeleteBtn?.addEventListener("click", () => {
        const ids = Array.from(checkedIds);
        if (ids.length) {
            openDeleteConfirmForIds(ids);
        }
    });

    inboxList?.addEventListener("click", (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        // Checkbox click
        const checkboxWrap = target.closest("[data-inq-check-wrap]");
        if (checkboxWrap) {
            event.stopPropagation();
            const checkbox = checkboxWrap.querySelector("[data-inq-checkbox]");
            if (checkbox) {
                const id = String(checkbox.dataset.inqCheckbox || "");
                if (checkbox.checked) {
                    checkedIds.add(id);
                } else {
                    checkedIds.delete(id);
                }
                const row = checkboxWrap.closest(".inq-row");
                row?.classList.toggle("is-checked", checkbox.checked);
                syncBulkSelectionBar(getFilteredMessages());
            }
            return;
        }

        // Quick delete click
        const quickDeleteBtn = target.closest("[data-inq-quick-delete]");
        if (quickDeleteBtn) {
            event.stopPropagation();
            const id = String(quickDeleteBtn.dataset.inqQuickDelete || "");
            const msg = messages.find((m) => String(m.id) === id);
            if (msg) {
                openDeleteConfirmForIds([id], msg.name);
            }
            return;
        }

        // Open row modal
        const row = target.closest("[data-message-open]");
        if (row) {
            openMessage(row.dataset.messageOpen || "");
        }
    });

    inboxList?.addEventListener("keydown", (event) => {
        if (event.target instanceof Element && event.target.closest("input, button")) return;
        if (event.key !== "Enter" && event.key !== " ") return;
        const row = event.target instanceof Element ? event.target.closest("[data-message-open]") : null;
        if (row) {
            event.preventDefault();
            openMessage(row.dataset.messageOpen || "");
        }
    });

    copyEmailButton?.addEventListener("click", async () => {
        const email = String(copyEmailButton.dataset.copyEmail || "").trim();
        if (!email || copyEmailButton.disabled) return;
        try {
            await copyTextToClipboard(email);
            if (copyResetTimer) {
                window.clearTimeout(copyResetTimer);
            }
            copyEmailButton.classList.add("is-copied");
            copyEmailButton.innerHTML = '<i class="bi bi-check2" aria-hidden="true"></i><span>Copied!</span>';
            copyResetTimer = window.setTimeout(() => {
                resetCopyEmailFeedback();
            }, 1800);
        } catch (_) {}
    });

    deleteButton?.addEventListener("click", () => {
        const selectedMessage = getSelectedMessage();
        if (selectedMessage) {
            openDeleteConfirmForIds([String(selectedMessage.id)], selectedMessage.name);
        }
    });

    deleteConfirmButton?.addEventListener("click", () => {
        void confirmDeleteMessages();
    });

    modalElement?.addEventListener("hidden.bs.modal", () => {
        resetCopyEmailFeedback();
        selectedMessageId = "";
        renderAll();
    });

    deleteModalElement?.addEventListener("hidden.bs.modal", () => {
        resetDeleteConfirmState();
    });

    void loadMessages();
});
