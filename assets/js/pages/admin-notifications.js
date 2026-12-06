document.addEventListener("DOMContentLoaded", () => {
    const notificationList = document.querySelector("[data-notification-list]");
    const filterButtons = Array.from(document.querySelectorAll("[data-an-filter]"));
    const countAllEl = document.getElementById("anCountAll");
    const countUnreadEl = document.getElementById("anCountUnread");
    const countBookingsEl = document.getElementById("anCountBookings");
    const countPaymentsEl = document.getElementById("anCountPayments");
    const markAllReadBtn = document.getElementById("markAllNotificationsReadBtn");
    const filterEmptyEl = document.getElementById("adminNotificationsFilterEmpty");
    const filterEmptyTitle = document.getElementById("adminNotificationsFilterEmptyTitle");
    const filterEmptyText = document.getElementById("adminNotificationsFilterEmptyText");

    const modalElement = document.getElementById("adminNotificationModal");
    const modal = modalElement && window.bootstrap?.Modal
        ? window.bootstrap.Modal.getOrCreateInstance(modalElement)
        : null;
    const modalTitle = document.getElementById("adminNotificationModalTitle");
    const modalMessage = document.getElementById("adminNotificationModalMessage");
    const modalReference = document.getElementById("adminNotificationModalReference");
    const modalTime = document.getElementById("adminNotificationModalTime");
    const modalIconWrap = document.getElementById("adminNotificationModalIconWrap");
    const modalIcon = document.getElementById("adminNotificationModalIcon");
    const modalStatusPill = document.getElementById("adminNotificationModalStatusPill");
    const modalOpenLink = document.getElementById("adminNotificationModalOpenLink");

    const deleteModalElement = document.getElementById("notificationDeleteModal");
    const deleteModal = deleteModalElement && window.bootstrap?.Modal
        ? window.bootstrap.Modal.getOrCreateInstance(deleteModalElement)
        : null;
    const confirmDeleteButton = deleteModalElement?.querySelector("[data-confirm-notification-delete]");

    let activeFilter = "all";
    let pendingDelete = null;
    let isMarkingAll = false;

    const getItems = () => Array.from(document.querySelectorAll("[data-admin-notification-item]"));

    const updateUnreadBadges = (unreadTotal) => {
        const count = Math.max(0, Number.parseInt(String(unreadTotal), 10) || 0);
        const badges = document.querySelectorAll(".admin-nav-badge, .admin-mobile-notification-badge");

        badges.forEach((badge) => {
            if (count === 0) {
                badge.remove();
                return;
            }

            badge.textContent = String(Math.min(count, 99));
            badge.setAttribute("aria-label", `${count} unread notifications`);
        });
    };

    const syncCountsAndFilter = () => {
        const items = getItems();
        const totalAll = items.length;
        const totalUnread = items.filter((item) => item.dataset.readStatus === "unread").length;
        const totalBookings = items.filter((item) => item.dataset.notificationCategory === "bookings").length;
        const totalPayments = items.filter((item) => item.dataset.notificationCategory === "payments").length;

        if (countAllEl) countAllEl.textContent = String(totalAll);
        if (countUnreadEl) countUnreadEl.textContent = String(totalUnread);
        if (countBookingsEl) countBookingsEl.textContent = String(totalBookings);
        if (countPaymentsEl) countPaymentsEl.textContent = String(totalPayments);

        if (markAllReadBtn) {
            markAllReadBtn.disabled = isMarkingAll || totalUnread === 0;
        }

        filterButtons.forEach((button) => {
            const isSelected = button.dataset.anFilter === activeFilter;
            button.classList.toggle("is-active", isSelected);
            button.setAttribute("aria-pressed", String(isSelected));
        });

        let visibleCount = 0;

        items.forEach((item) => {
            const isUnread = item.dataset.readStatus === "unread";
            const category = item.dataset.notificationCategory || "";
            let shouldShow = true;

            if (activeFilter === "unread") {
                shouldShow = isUnread;
            } else if (activeFilter === "bookings") {
                shouldShow = category === "bookings";
            } else if (activeFilter === "payments") {
                shouldShow = category === "payments";
            }

            item.hidden = !shouldShow;
            if (shouldShow) {
                visibleCount += 1;
            }
        });

        if (filterEmptyEl) {
            const showFilterEmpty = totalAll > 0 && visibleCount === 0;
            filterEmptyEl.hidden = !showFilterEmpty;

            if (showFilterEmpty) {
                if (activeFilter === "unread") {
                    if (filterEmptyTitle) filterEmptyTitle.textContent = "You're all caught up";
                    if (filterEmptyText) filterEmptyText.textContent = "All admin notifications have been read.";
                } else if (activeFilter === "bookings") {
                    if (filterEmptyTitle) filterEmptyTitle.textContent = "No booking notifications";
                    if (filterEmptyText) filterEmptyText.textContent = "New booking requests and cancellations will appear here.";
                } else if (activeFilter === "payments") {
                    if (filterEmptyTitle) filterEmptyTitle.textContent = "No payment notifications";
                    if (filterEmptyText) filterEmptyText.textContent = "Payment confirmations and overdue reminders will appear here.";
                } else {
                    if (filterEmptyTitle) filterEmptyTitle.textContent = "No notifications found";
                    if (filterEmptyText) filterEmptyText.textContent = "No alerts match this filter right now.";
                }
            }
        }
    };

    const markReadLocally = (item) => {
        if (!item || item.dataset.readStatus !== "unread") {
            return;
        }

        item.dataset.readStatus = "read";
        item.classList.remove("is-unread");
        item.classList.add("is-read");
    };

    const persistRead = async (item) => {
        const notificationId = Number.parseInt(item?.dataset?.notificationId || "0", 10);

        if (!notificationId) {
            return;
        }

        try {
            const response = await fetch("api/admin-notifications/mark-read.php", {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json"
                },
                credentials: "same-origin",
                body: JSON.stringify({
                    notification_id: notificationId
                })
            });

            const result = await response.json();
            if (!response.ok || result.ok === false || result.success === false) {
                throw new Error(result.message || "Notification could not be marked as read.");
            }

            updateUnreadBadges(result.unread_total ?? result.data?.unread_total ?? 0);
        } catch (error) {
            // Keep UI responsive even if background persist fails.
        }
    };

    const markAllAsRead = async () => {
        if (isMarkingAll) {
            return;
        }

        const unreadItems = getItems().filter((item) => item.dataset.readStatus === "unread");
        if (!unreadItems.length) {
            return;
        }

        isMarkingAll = true;
        if (markAllReadBtn) {
            markAllReadBtn.disabled = true;
        }

        unreadItems.forEach((item) => markReadLocally(item));
        updateUnreadBadges(0);
        syncCountsAndFilter();

        try {
            const response = await fetch("api/admin-notifications/mark-read.php", {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json"
                },
                credentials: "same-origin",
                body: JSON.stringify({ mark_all: true })
            });

            const result = await response.json();
            if (response.ok && result.ok !== false && result.success !== false) {
                updateUnreadBadges(result.unread_total ?? result.data?.unread_total ?? 0);
            }
        } catch (error) {
            // Keep UI responsive.
        } finally {
            isMarkingAll = false;
            syncCountsAndFilter();
        }
    };

    const deleteNotification = async (item, button) => {
        const notificationId = Number.parseInt(item?.dataset.notificationId || "0", 10);
        if (!notificationId) {
            return;
        }

        button.disabled = true;
        if (confirmDeleteButton) {
            confirmDeleteButton.disabled = true;
            confirmDeleteButton.textContent = "Deleting...";
        }

        try {
            const response = await fetch("api/admin-notifications/delete.php", {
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

            if (notificationList && !notificationList.querySelector("[data-admin-notification-item]")) {
                notificationList.innerHTML = '<article class="admin-notification-empty"><span class="admin-notification-empty__icon" aria-hidden="true"><i class="bi bi-bell"></i></span><div><h2>No notifications yet</h2><p>New booking requests, customer cancellations, and payment alerts will appear here.</p></div></article>';
            }

            syncCountsAndFilter();
        } catch (error) {
            window.alert(error.message || "Notification could not be deleted.");
            button.disabled = false;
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
        const message = item.dataset.notificationMessage || "Notification details";
        const reference = item.dataset.notificationReference || "No reference";
        const time = item.dataset.notificationTime || "";
        const href = item.dataset.notificationHref || "admin-notifications.php";
        const icon = item.dataset.notificationIcon || "bi-bell";
        const statusLabel = item.dataset.notificationStatusLabel || "Alert";
        const tone = item.dataset.notificationTone || "neutral";
        const wasUnread = item.dataset.readStatus === "unread";

        if (modalTitle) modalTitle.textContent = title;
        if (modalMessage) modalMessage.textContent = message;
        if (modalReference) modalReference.textContent = reference;
        if (modalTime) modalTime.textContent = time;
        if (modalIcon) modalIcon.className = `bi ${icon}`;

        if (modalIconWrap) {
            modalIconWrap.className = `admin-notification-modal__icon an-icon--${tone}`;
        }
        if (modalStatusPill) {
            modalStatusPill.textContent = statusLabel;
            modalStatusPill.className = `an-type-pill an-type-pill--${tone}`;
        }
        if (modalOpenLink) {
            modalOpenLink.href = href;
            modalOpenLink.hidden = href === "" || href === "admin-notifications.php";
        }

        markReadLocally(item);

        if (wasUnread) {
            const remainingUnread = getItems().filter((el) => el.dataset.readStatus === "unread").length;
            updateUnreadBadges(remainingUnread);
            syncCountsAndFilter();
            void persistRead(item);
        }

        modal?.show();
    };

    filterButtons.forEach((button) => {
        button.addEventListener("click", () => {
            activeFilter = button.dataset.anFilter || "all";
            syncCountsAndFilter();
        });
    });

    markAllReadBtn?.addEventListener("click", () => {
        void markAllAsRead();
    });

    getItems().forEach((item) => {
        const deleteButton = item.querySelector("[data-delete-notification]");
        deleteButton?.addEventListener("click", (event) => {
            event.stopPropagation();
            pendingDelete = { item, button: deleteButton };
            deleteModal?.show();
        });
        deleteButton?.addEventListener("keydown", (event) => event.stopPropagation());

        item.addEventListener("click", () => {
            openNotification(item);
        });

        item.addEventListener("keydown", (event) => {
            if (event.key !== "Enter" && event.key !== " ") {
                return;
            }
            event.preventDefault();
            openNotification(item);
        });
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
