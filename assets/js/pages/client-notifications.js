document.addEventListener("DOMContentLoaded", () => {
    const notificationList = document.querySelector("[data-notification-list]");
    const filterButtons = Array.from(document.querySelectorAll("[data-cn-filter]"));
    const markAllReadBtn = document.getElementById("markAllClientNotificationsReadBtn");
    const filterEmptyEl = document.getElementById("clientNotificationsFilterEmpty");
    const filterEmptyTitle = document.getElementById("clientNotificationsFilterEmptyTitle");
    const filterEmptyText = document.getElementById("clientNotificationsFilterEmptyText");
    const modalElement = document.getElementById("clientNotificationModal");
    const modal = modalElement && window.bootstrap?.Modal
        ? window.bootstrap.Modal.getOrCreateInstance(modalElement)
        : null;
    const modalIconEl = document.getElementById("clientNotificationModalIcon");
    const modalActionLink = document.getElementById("clientNotificationModalActionLink");
    const modalActionLabel = document.getElementById("clientNotificationModalActionLabel");
    const deleteModalElement = document.getElementById("notificationDeleteModal");
    const deleteModal = deleteModalElement && window.bootstrap?.Modal
        ? window.bootstrap.Modal.getOrCreateInstance(deleteModalElement)
        : null;
    const confirmDeleteButton = deleteModalElement?.querySelector("[data-confirm-notification-delete]");

    let activeFilter = "all";
    let pendingDelete = null;

    const modalFields = {
        title: modalElement?.querySelector("[data-notification-modal-title]"),
        message: modalElement?.querySelector("[data-notification-modal-message]"),
        reference: modalElement?.querySelector("[data-notification-modal-reference]"),
        time: modalElement?.querySelector("[data-notification-modal-time]"),
        event: modalElement?.querySelector("[data-notification-modal-event]"),
        status: modalElement?.querySelector("[data-notification-modal-status]")
    };

    const getItems = () => Array.from(document.querySelectorAll("[data-notification-item]"));

    const setText = (element, value) => {
        if (element) {
            element.textContent = value || "";
        }
    };

    const updateUnreadBadges = (unreadTotal) => {
        const count = Math.max(0, Number.parseInt(String(unreadTotal), 10) || 0);

        document.querySelectorAll("[data-client-notification-badge]").forEach((badge) => {
            if (count === 0) {
                badge.remove();
                return;
            }

            badge.textContent = String(Math.min(count, 99));
            badge.setAttribute("aria-label", `${count} unread notifications`);
        });
    };

    const syncCountsAndFilter = () => {
        const allItems = getItems();
        const unreadItems = allItems.filter((item) => item.dataset.readStatus === "unread");
        const bookingItems = allItems.filter((item) => item.dataset.notificationCategory === "bookings");
        const paymentItems = allItems.filter((item) => item.dataset.notificationCategory === "payments");

        setText(document.getElementById("cnCountAll"), String(allItems.length));
        setText(document.getElementById("cnCountUnread"), String(unreadItems.length));
        setText(document.getElementById("cnCountBookings"), String(bookingItems.length));
        setText(document.getElementById("cnCountPayments"), String(paymentItems.length));

        if (markAllReadBtn) {
            markAllReadBtn.disabled = unreadItems.length === 0;
        }

        let visibleCount = 0;
        allItems.forEach((item) => {
            let matches = true;
            if (activeFilter === "unread") {
                matches = item.dataset.readStatus === "unread";
            } else if (activeFilter === "bookings") {
                matches = item.dataset.notificationCategory === "bookings";
            } else if (activeFilter === "payments") {
                matches = item.dataset.notificationCategory === "payments";
            }
            item.hidden = !matches;
            if (matches) visibleCount++;
        });

        if (filterEmptyEl) {
            const showFilterEmpty = allItems.length > 0 && visibleCount === 0;
            filterEmptyEl.hidden = !showFilterEmpty;
            if (showFilterEmpty) {
                if (activeFilter === "unread") {
                    setText(filterEmptyTitle, "You're all caught up");
                    setText(filterEmptyText, "All your notifications have been read.");
                } else if (activeFilter === "payments") {
                    setText(filterEmptyTitle, "No billing or add-on alerts");
                    setText(filterEmptyText, "Payment confirmations and add-on updates will appear here.");
                } else {
                    setText(filterEmptyTitle, "No booking alerts");
                    setText(filterEmptyText, "Reservation and office visit updates will appear here.");
                }
            }
        }
    };

    const markItemRead = (item) => {
        if (!item || item.dataset.readStatus !== "unread") {
            return;
        }

        item.dataset.readStatus = "read";
        item.classList.remove("is-unread");
        item.classList.add("is-read");

        const unreadCount = getItems().filter((notificationItem) => notificationItem.dataset.readStatus === "unread").length;
        updateUnreadBadges(unreadCount);
        syncCountsAndFilter();
    };

    const persistReadStatus = async (item) => {
        const notificationId = Number.parseInt(item?.dataset.notificationId || "0", 10);
        if (!notificationId) {
            return;
        }

        try {
            const response = await fetch("api/notifications/mark-read.php", {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json"
                },
                credentials: "same-origin",
                body: JSON.stringify({ notification_id: notificationId })
            });

            const result = await response.json();
            if (!response.ok || result.ok === false || result.success === false) {
                throw new Error(result.message || "Notification could not be marked as read.");
            }

            updateUnreadBadges(result.unread_total ?? result.data?.unread_total ?? 0);
        } catch (_) {
            // Keep smooth optimistic state
        }
    };

    const markAllAsRead = async () => {
        if (!markAllReadBtn || markAllReadBtn.disabled) {
            return;
        }

        const originalHtml = markAllReadBtn.innerHTML;
        markAllReadBtn.disabled = true;
        markAllReadBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span><span>Marking...</span>`;

        try {
            const response = await fetch("api/notifications/mark-read.php", {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json"
                },
                credentials: "same-origin",
                body: JSON.stringify({ mark_all: true })
            });
            const result = await response.json();
            if (!response.ok || result.ok === false || result.success === false) {
                throw new Error(result.message || "Could not mark all notifications as read.");
            }

            getItems().forEach((item) => {
                item.dataset.readStatus = "read";
                item.classList.remove("is-unread");
                item.classList.add("is-read");
            });

            updateUnreadBadges(0);
            syncCountsAndFilter();
        } catch (_) {
            // Re-sync current state
            syncCountsAndFilter();
        } finally {
            markAllReadBtn.innerHTML = originalHtml;
            syncCountsAndFilter();
        }
    };

    const deleteNotification = async (item, button) => {
        const notificationId = Number.parseInt(item?.dataset.notificationId || "0", 10);
        if (!notificationId) {
            return;
        }

        if (button) button.disabled = true;
        if (confirmDeleteButton) {
            confirmDeleteButton.disabled = true;
            confirmDeleteButton.textContent = "Deleting...";
        }

        try {
            const response = await fetch("api/notifications/delete.php", {
                method: "POST",
                headers: { Accept: "application/json", "Content-Type": "application/json" },
                credentials: "same-origin",
                body: JSON.stringify({ notification_id: notificationId })
            });
            const result = await response.json();
            if (!response.ok || result.ok === false || result.success === false) {
                throw new Error(result.message || "Notification could not be deleted.");
            }

            item.remove();
            deleteModal?.hide();
            pendingDelete = null;
            updateUnreadBadges(result.unread_total ?? result.data?.unread_total ?? 0);

            if (notificationList && !notificationList.querySelector("[data-notification-item]")) {
                notificationList.innerHTML = '<article class="client-notification-empty"><span class="client-notification-empty__icon" aria-hidden="true"><i class="bi bi-bell"></i></span><h2>No notifications yet</h2><p>Your booking, add-on, and payment updates will appear here after you submit a request.</p></article>';
            }
            syncCountsAndFilter();
        } catch (error) {
            window.alert(error.message || "Notification could not be deleted.");
            if (button) button.disabled = false;
        } finally {
            if (confirmDeleteButton) {
                confirmDeleteButton.disabled = false;
                confirmDeleteButton.textContent = "Delete";
            }
        }
    };

    const openNotification = (item) => {
        if (!item) {
            return;
        }

        const title = item.dataset.notificationTitle || "Notification";
        const message = item.dataset.notificationMessage || "Your booking was updated.";
        const reference = item.dataset.notificationReference || "Reference pending";
        const time = item.dataset.notificationTime || "Just now";
        const eventLabel = item.dataset.notificationEvent || "Booking";
        const statusLabel = item.dataset.notificationStatusLabel || "Booking Update";
        const href = item.dataset.notificationHref || "client-my-bookings.php";
        const icon = item.dataset.notificationIcon || "bi-bell-fill";

        setText(modalFields.title, title);
        setText(modalFields.message, message);
        setText(modalFields.reference, reference);
        setText(modalFields.time, time);
        setText(modalFields.event, eventLabel);
        setText(modalFields.status, statusLabel);

        if (modalIconEl) {
            modalIconEl.innerHTML = `<i class="bi ${icon}" aria-hidden="true"></i>`;
        }
        if (modalActionLink) {
            modalActionLink.href = href;
        }
        if (modalActionLabel) {
            modalActionLabel.textContent = href.includes("billing") ? "Open Billing" : "View My Bookings";
        }

        const wasUnread = item.dataset.readStatus === "unread";
        markItemRead(item);
        if (wasUnread) {
            void persistReadStatus(item);
        }

        if (modal) {
            modal.show();
            return;
        }

        window.alert(`${title}\n\n${message}`);
    };

    filterButtons.forEach((btn) => {
        btn.addEventListener("click", () => {
            activeFilter = btn.dataset.cnFilter || "all";
            filterButtons.forEach((other) => {
                const isActive = other === btn;
                other.classList.toggle("is-active", isActive);
                other.setAttribute("aria-pressed", isActive ? "true" : "false");
            });
            syncCountsAndFilter();
        });
    });

    markAllReadBtn?.addEventListener("click", () => {
        void markAllAsRead();
    });

    notificationList?.addEventListener("click", (event) => {
        const deleteButton = event.target.closest("[data-delete-notification]");
        if (deleteButton) {
            event.stopPropagation();
            const item = deleteButton.closest("[data-notification-item]");
            if (item) {
                pendingDelete = { item, button: deleteButton };
                deleteModal?.show();
            }
            return;
        }

        const item = event.target.closest("[data-notification-item]");
        if (item) {
            openNotification(item);
        }
    });

    notificationList?.addEventListener("keydown", (event) => {
        if (event.target.closest("[data-delete-notification]")) {
            return;
        }
        if (event.key !== "Enter" && event.key !== " ") {
            return;
        }
        const item = event.target.closest("[data-notification-item]");
        if (item) {
            event.preventDefault();
            openNotification(item);
        }
    });

    confirmDeleteButton?.addEventListener("click", () => {
        if (pendingDelete) {
            void deleteNotification(pendingDelete.item, pendingDelete.button);
        }
    });

    deleteModalElement?.addEventListener("hidden.bs.modal", () => {
        pendingDelete = null;
    });

    syncCountsAndFilter();
});
