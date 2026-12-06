document.addEventListener("DOMContentLoaded", () => {
    const catalogApi = window.EmariohPackageCatalog;
    const packagesSection = document.getElementById("package-management");

    if (!catalogApi || !packagesSection) {
        return;
    }

    // Main view elements
    const addPackageButton = document.getElementById("addPackageButton");
    const filterButtons = Array.from(document.querySelectorAll("[data-package-filter]"));
    const filterCountAll = document.getElementById("pkgFilterCountAll");
    const filterCountPerHead = document.getElementById("pkgFilterCountPerHead");
    const filterCountCelebration = document.getElementById("pkgFilterCountCelebration");
    const filterCountHidden = document.getElementById("pkgFilterCountHidden");
    const catalogFeedback = document.getElementById("packageCatalogFeedback");
    const perHeadGroup = document.getElementById("perHeadPackagesGroup");
    const perHeadGrid = document.getElementById("perHeadPackagesAdminGrid");
    const perHeadGroupCount = document.getElementById("perHeadGroupCount");
    const celebrationGroup = document.getElementById("celebrationPackagesGroup");
    const celebrationGrid = document.getElementById("celebrationPackagesAdminGrid");
    const celebrationGroupCount = document.getElementById("celebrationGroupCount");
    const emptyState = document.getElementById("packageEmptyState");
    const resetFiltersButton = document.getElementById("packageResetFiltersButton");

    // Editor modal elements
    const editorModalEl = document.getElementById("packageEditorModal");
    const editorModalTypeBadge = document.getElementById("packageModalTypeBadge");
    const editorModalTitle = document.getElementById("packageModalTitle");
    const editorModalSubtitle = document.getElementById("packageModalSubtitle");
    const packageTypeSwitchSection = document.getElementById("packageTypeSwitchSection");
    const packageForm = document.getElementById("packageManagerForm");
    const packageIdField = document.getElementById("packageId");
    const packageNameField = document.getElementById("packageName");
    const packageRateField = document.getElementById("packageRate");
    const packageGuestsField = document.getElementById("packageGuests");
    const packageInclusionsField = document.getElementById("packageInclusions");
    const packageInclusionCount = document.getElementById("packageInclusionCount");
    const perHeadPricingFields = document.getElementById("perHeadPricingFields");
    const celebrationPricingFields = document.getElementById("celebrationPricingFields");
    const packageTierRows = document.getElementById("packageTierRows");
    const addPackageTierBtn = document.getElementById("addPackageTierBtn");
    const packageSaveButton = document.getElementById("packageSaveButton");
    const packageModalFeedback = document.getElementById("packageModalFeedback");
    const groupOptionLabels = Array.from(document.querySelectorAll("[data-pkg-group-option]"));
    const groupRadioInputs = Array.from(document.querySelectorAll('input[name="packageGroup"]'));

    // Delete modal elements
    const deleteModalEl = document.getElementById("packageDeleteModal");
    const deleteModalText = document.getElementById("packageDeleteModalText");
    const deleteModalSummary = document.getElementById("packageDeleteModalSummary");
    const deleteConfirmButton = document.getElementById("packageDeleteConfirmButton");

    const editorModal = editorModalEl && window.bootstrap?.Modal
        ? window.bootstrap.Modal.getOrCreateInstance(editorModalEl)
        : null;
    const deleteModal = deleteModalEl && window.bootstrap?.Modal
        ? window.bootstrap.Modal.getOrCreateInstance(deleteModalEl)
        : null;

    let activeFilter = "all";
    let isSavingCatalog = false;
    let pendingDeletePackageId = "";
    let feedbackTimer = null;

    function resolveApiUrl(path) {
        return window.EmariohRuntime?.resolveUrl
            ? window.EmariohRuntime.resolveUrl(path)
            : path;
    }

    function escapeHtml(value) {
        return String(value || "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#39;");
    }

    function parseInclusions(value) {
        return String(value || "")
            .split(/\r?\n/)
            .map((item) => item.trim())
            .filter(Boolean);
    }

    function getSelectedGroup() {
        const checked = groupRadioInputs.find((input) => input.checked);
        return checked?.value === "celebration" ? "celebration" : "per-head";
    }

    function setSelectedGroup(group) {
        const nextGroup = group === "celebration" ? "celebration" : "per-head";

        groupRadioInputs.forEach((input) => {
            input.checked = input.value === nextGroup;
        });

        groupOptionLabels.forEach((label) => {
            label.classList.toggle("is-selected", label.dataset.pkgGroupOption === nextGroup);
        });

        if (perHeadPricingFields) {
            perHeadPricingFields.hidden = nextGroup !== "per-head";
        }
        if (celebrationPricingFields) {
            celebrationPricingFields.hidden = nextGroup !== "celebration";
        }

        if (nextGroup === "celebration" && packageTierRows && !packageTierRows.children.length) {
            appendTierRow("50pax", "P50,000");
            appendTierRow("100pax", "P85,000");
            appendTierRow("150pax", "P120,000");
        }
    }

    function updateInclusionCounter() {
        if (!packageInclusionCount || !packageInclusionsField) {
            return;
        }
        const count = parseInclusions(packageInclusionsField.value).length;
        packageInclusionCount.textContent = `${count} ${count === 1 ? "item" : "items"}`;
    }

    function showCatalogFeedback(message = "", state = "success") {
        if (!catalogFeedback) {
            return;
        }

        if (feedbackTimer) {
            window.clearTimeout(feedbackTimer);
            feedbackTimer = null;
        }

        if (!message) {
            catalogFeedback.hidden = true;
            catalogFeedback.textContent = "";
            catalogFeedback.className = "pkg-feedback-banner";
            return;
        }

        const iconClass = state === "error"
            ? "bi-exclamation-circle"
            : "bi-check-circle-fill";

        catalogFeedback.hidden = false;
        catalogFeedback.className = `pkg-feedback-banner is-${state}`;
        catalogFeedback.innerHTML = `<i class="bi ${iconClass}" aria-hidden="true"></i><span>${escapeHtml(message)}</span>`;

        if (state === "success") {
            feedbackTimer = window.setTimeout(() => {
                catalogFeedback.hidden = true;
            }, 5500);
        }
    }

    function showModalFeedback(message = "", state = "error") {
        if (!packageModalFeedback) {
            return;
        }

        if (!message) {
            packageModalFeedback.hidden = true;
            packageModalFeedback.textContent = "";
            packageModalFeedback.className = "pkg-modal-feedback";
            return;
        }

        packageModalFeedback.hidden = false;
        packageModalFeedback.textContent = message;
        packageModalFeedback.className = `pkg-modal-feedback is-${state}`;
    }

    function syncTierRowRemoveButtons() {
        if (!packageTierRows) {
            return;
        }
        const rows = Array.from(packageTierRows.querySelectorAll(".pkg-tier-row"));
        rows.forEach((row) => {
            const removeBtn = row.querySelector("[data-remove-tier]");
            if (removeBtn) {
                removeBtn.disabled = rows.length <= 1;
            }
        });
    }

    function appendTierRow(label = "", price = "") {
        if (!packageTierRows) {
            return;
        }

        const row = document.createElement("div");
        row.className = "pkg-tier-row";
        row.innerHTML = `
            <input type="text" class="settings-input" data-tier-label placeholder="e.g. 50pax" value="${escapeHtml(label)}" aria-label="Guest tier label">
            <input type="text" class="settings-input" data-tier-price placeholder="e.g. P50,000" value="${escapeHtml(price)}" aria-label="Package price">
            <button type="button" class="pkg-tier-row__remove" data-remove-tier aria-label="Remove tier" title="Remove tier">
                <i class="bi bi-trash3"></i>
            </button>
        `;
        packageTierRows.appendChild(row);
        syncTierRowRemoveButtons();
    }

    function extractPackageTiers(packageItem) {
        if (Array.isArray(packageItem?.pricingTiers) && packageItem.pricingTiers.length) {
            const valid = packageItem.pricingTiers
                .map((tier) => ({
                    label: String(tier?.label || "").trim(),
                    price: String(tier?.price || "").trim()
                }))
                .filter((tier) => tier.label && tier.price);

            if (valid.length) {
                return valid;
            }
        }

        const guestParts = String(packageItem?.guestLabel || "")
            .split("|")
            .map((item) => item.trim())
            .filter(Boolean);
        const rateParts = String(packageItem?.rateLabel || "")
            .split("|")
            .map((item) => item.trim())
            .filter(Boolean);

        if (guestParts.length && guestParts.length === rateParts.length) {
            return guestParts.map((label, index) => ({
                label,
                price: rateParts[index]
            }));
        }

        if (packageItem?.guestLabel && packageItem?.rateLabel) {
            return [{
                label: String(packageItem.guestLabel).trim(),
                price: String(packageItem.rateLabel).trim()
            }];
        }

        return [];
    }

    function mapDownPaymentTiers(pricingTiers, existingPackage = null) {
        const existingByLabel = new Map();
        const existingRows = Array.isArray(existingPackage?.downPaymentTiers)
            ? existingPackage.downPaymentTiers
            : [];

        existingRows.forEach((tier) => {
            const key = String(tier?.label || "").trim().toLowerCase();
            if (key) {
                existingByLabel.set(key, String(tier?.amount || "").trim());
            }
        });

        const fallbackAmount = String(existingPackage?.downPaymentAmount || "").trim();

        return pricingTiers.map((tier, index) => {
            const key = tier.label.toLowerCase();
            const amount = existingByLabel.has(key)
                ? existingByLabel.get(key)
                : (existingRows[index] ? String(existingRows[index].amount || "").trim() : fallbackAmount);

            return {
                label: tier.label,
                amount: amount || ""
            };
        });
    }

    function buildUniqueId(name, existingId = "") {
        if (existingId) {
            return existingId;
        }
        const currentCatalog = catalogApi.getCatalog();
        const baseId = catalogApi.slugify(name) || "package";
        let nextId = baseId;
        let suffix = 2;

        while (currentCatalog.some((item) => item.id === nextId)) {
            nextId = `${baseId}-${suffix}`;
            suffix += 1;
        }

        return nextId;
    }

    async function persistCatalogToServer(nextCatalog) {
        const response = await fetch(resolveApiUrl("api/packages/save-service-rules.php"), {
            method: "POST",
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json"
            },
            credentials: "same-origin",
            body: JSON.stringify({
                packages: nextCatalog
            })
        });

        const rawText = await response.text();
        let parsedPayload = {};

        try {
            parsedPayload = rawText ? JSON.parse(rawText) : {};
        } catch (error) {
            parsedPayload = {};
        }

        if (!response.ok || parsedPayload.ok === false) {
            throw new Error(parsedPayload.message || "Packages could not be saved right now.");
        }

        const savedCatalog = Array.isArray(parsedPayload.catalog) && parsedPayload.catalog.length
            ? parsedPayload.catalog
            : nextCatalog;

        return catalogApi.saveCatalog(savedCatalog);
    }

    function setSavingState(saving) {
        isSavingCatalog = Boolean(saving);

        if (packageSaveButton) {
            packageSaveButton.disabled = isSavingCatalog;
            packageSaveButton.innerHTML = isSavingCatalog
                ? `<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>Saving...</span>`
                : `<i class="bi bi-check2-circle"></i><span>${packageIdField?.value ? "Save Changes" : "Add Package"}</span>`;
        }

        if (deleteConfirmButton) {
            deleteConfirmButton.disabled = isSavingCatalog;
            deleteConfirmButton.textContent = isSavingCatalog ? "Deleting..." : "Yes, Delete";
        }

        if (addPackageButton) {
            addPackageButton.disabled = isSavingCatalog;
        }

        packagesSection.querySelectorAll("[data-package-action], [data-add-package-group]").forEach((button) => {
            button.disabled = isSavingCatalog;
        });
    }

    function openAddModal(lockedGroup = "") {
        packageForm?.reset();
        if (packageIdField) packageIdField.value = "";
        if (packageGuestsField) packageGuestsField.value = "Minimum of 50 persons";
        if (packageRateField) packageRateField.value = "";
        if (packageInclusionsField) packageInclusionsField.value = "";
        if (packageTierRows) packageTierRows.innerHTML = "";

        const initialGroup = lockedGroup === "celebration" ? "celebration" : "per-head";
        const isLocked = lockedGroup === "per-head" || lockedGroup === "celebration";

        setSelectedGroup(initialGroup);
        updateInclusionCounter();
        showModalFeedback("");

        if (packageTypeSwitchSection) {
            packageTypeSwitchSection.hidden = isLocked;
        }
        if (editorModalTypeBadge) {
            editorModalTypeBadge.hidden = !isLocked;
            editorModalTypeBadge.textContent = initialGroup === "celebration"
                ? "Celebration Package"
                : "Per-Head Package";
        }
        if (editorModalTitle) {
            editorModalTitle.textContent = isLocked
                ? (initialGroup === "celebration" ? "Add Celebration Package" : "Add Per-Head Package")
                : "Add New Package";
        }
        if (editorModalSubtitle) {
            editorModalSubtitle.textContent = "Create a new catering package for the Public Page and Client Booking form.";
        }
        if (packageSaveButton) {
            packageSaveButton.innerHTML = `<i class="bi bi-check2-circle"></i><span>Add Package</span>`;
        }

        editorModal?.show();
    }

    function openEditModal(packageItem) {
        if (!packageItem) {
            return;
        }

        packageForm?.reset();
        if (packageIdField) packageIdField.value = packageItem.id;
        if (packageNameField) packageNameField.value = packageItem.name || "";
        if (packageInclusionsField) {
            packageInclusionsField.value = Array.isArray(packageItem.inclusions)
                ? packageItem.inclusions.join("\n")
                : "";
        }

        const group = packageItem.group === "celebration" ? "celebration" : "per-head";
        if (packageTierRows) {
            packageTierRows.innerHTML = "";
        }

        if (group === "celebration") {
            const tiers = extractPackageTiers(packageItem);
            if (tiers.length) {
                tiers.forEach((tier) => appendTierRow(tier.label, tier.price));
            } else {
                appendTierRow("50pax", "P50,000");
            }
            if (packageRateField) packageRateField.value = "";
            if (packageGuestsField) packageGuestsField.value = "Minimum of 50 persons";
        } else {
            if (packageRateField) packageRateField.value = packageItem.rateLabel || "";
            if (packageGuestsField) packageGuestsField.value = packageItem.guestLabel || "";
        }

        setSelectedGroup(group);
        updateInclusionCounter();
        showModalFeedback("");

        // Hide the Per-Head vs Celebration switcher when editing an existing package
        if (packageTypeSwitchSection) {
            packageTypeSwitchSection.hidden = true;
        }
        if (editorModalTypeBadge) {
            editorModalTypeBadge.hidden = false;
            editorModalTypeBadge.textContent = group === "celebration"
                ? "Celebration Package"
                : "Per-Head Package";
        }
        if (editorModalTitle) editorModalTitle.textContent = `Edit ${packageItem.name}`;
        if (editorModalSubtitle) {
            editorModalSubtitle.textContent = group === "celebration"
                ? "Update guest tiers, package prices, or inclusions."
                : "Update per-head rate, minimum guests, or menu inclusions.";
        }
        if (packageSaveButton) {
            packageSaveButton.innerHTML = `<i class="bi bi-check2-circle"></i><span>Save Changes</span>`;
        }

        editorModal?.show();
    }

    function openDeleteModal(packageItem) {
        if (!packageItem) {
            return;
        }

        pendingDeletePackageId = packageItem.id;
        if (deleteModalText) {
            deleteModalText.textContent = `Are you sure you want to remove "${packageItem.name}"?`;
        }
        if (deleteModalSummary) {
            const groupLabel = packageItem.group === "celebration" ? "Celebration Package" : "Per-Head Package";
            deleteModalSummary.innerHTML = `
                <div class="service-confirm-summary__row">
                    <span>Package</span>
                    <strong>${escapeHtml(packageItem.name)}</strong>
                </div>
                <div class="service-confirm-summary__row">
                    <span>Type</span>
                    <strong>${escapeHtml(groupLabel)}</strong>
                </div>
                <div class="service-confirm-summary__row">
                    <span>Pricing</span>
                    <strong>${escapeHtml(packageItem.rateLabel)}</strong>
                </div>
            `;
        }

        deleteModal?.show();
    }

    function getStatusBadgeMeta(status) {
        if (status === "active") {
            return { label: "Active", modifier: "active" };
        }
        if (status === "review") {
            return { label: "Draft", modifier: "review" };
        }
        return { label: "Hidden", modifier: "inactive" };
    }

    function renderPerHeadCard(packageItem) {
        const statusMeta = getStatusBadgeMeta(packageItem.status);
        const isActive = packageItem.status === "active";
        const inclusions = Array.isArray(packageItem.inclusions) ? packageItem.inclusions : [];
        const toggleLabel = isActive ? "Hide" : "Show";
        const toggleIcon = isActive ? "bi-eye-slash" : "bi-eye";

        return `
            <article class="pkg-card pkg-card--per-head${packageItem.status === "inactive" ? " pkg-card--inactive" : ""}">
                <div class="pkg-card__head">
                    <div class="pkg-card__title-wrap">
                        <span class="pkg-card__price">${escapeHtml(packageItem.rateLabel)}</span>
                        <h4 class="pkg-card__name">${escapeHtml(packageItem.name)}</h4>
                        <div class="pkg-card__meta">
                            <span class="pkg-card__meta-item"><i class="bi bi-people"></i>${escapeHtml(packageItem.guestLabel)}</span>
                        </div>
                    </div>
                    <span class="pkg-status-badge pkg-status-badge--${statusMeta.modifier}">${escapeHtml(statusMeta.label)}</span>
                </div>

                <div class="pkg-card__body">
                    ${packageItem.description ? `<p class="pkg-card__desc">${escapeHtml(packageItem.description)}</p>` : ""}

                    <div>
                        <div class="pkg-inclusions-head">
                            <span class="pkg-inclusions-label">Menu &amp; Inclusions</span>
                            <span class="pkg-inclusions-count">${inclusions.length} ${inclusions.length === 1 ? "item" : "items"}</span>
                        </div>
                        <ul class="pkg-inclusions-list">
                            ${inclusions.map((item) => `<li><i class="bi bi-check2"></i><span>${escapeHtml(item)}</span></li>`).join("")}
                        </ul>
                    </div>
                </div>

                <div class="pkg-card__footer">
                    <div class="pkg-card__actions-left">
                        <button class="action-btn action-btn--soft" type="button" data-package-action="edit" data-package-id="${escapeHtml(packageItem.id)}">
                            <i class="bi bi-pencil"></i>
                            <span>Edit</span>
                        </button>
                        <button class="action-btn action-btn--ghost" type="button" data-package-action="toggle" data-package-id="${escapeHtml(packageItem.id)}">
                            <i class="bi ${toggleIcon}"></i>
                            <span>${toggleLabel}</span>
                        </button>
                    </div>
                    <button class="action-btn action-btn--ghost pkg-btn-delete" type="button" data-package-action="delete" data-package-id="${escapeHtml(packageItem.id)}" aria-label="Delete ${escapeHtml(packageItem.name)}">
                        <i class="bi bi-trash3"></i>
                        <span>Delete</span>
                    </button>
                </div>
            </article>
        `;
    }

    function renderCelebrationCard(packageItem) {
        const statusMeta = getStatusBadgeMeta(packageItem.status);
        const isActive = packageItem.status === "active";
        const tiers = extractPackageTiers(packageItem);
        const inclusions = Array.isArray(packageItem.inclusions) ? packageItem.inclusions : [];
        const toggleLabel = isActive ? "Hide" : "Show";
        const toggleIcon = isActive ? "bi-eye-slash" : "bi-eye";

        return `
            <article class="pkg-card pkg-card--celebration${packageItem.status === "inactive" ? " pkg-card--inactive" : ""}">
                <div class="pkg-card__head">
                    <div class="pkg-card__title-wrap">
                        <h4 class="pkg-card__name">${escapeHtml(packageItem.name)}</h4>
                        ${packageItem.description ? `<p class="pkg-card__desc">${escapeHtml(packageItem.description)}</p>` : ""}
                    </div>
                    <span class="pkg-status-badge pkg-status-badge--${statusMeta.modifier}">${escapeHtml(statusMeta.label)}</span>
                </div>

                <div class="pkg-card__body">
                    <div class="pkg-tier-strip">
                        ${tiers.map((tier) => `
                            <div class="pkg-tier-pill">
                                <span class="pkg-tier-pill__pax">${escapeHtml(tier.label)}</span>
                                <span class="pkg-tier-pill__sep" aria-hidden="true"></span>
                                <span class="pkg-tier-pill__price">${escapeHtml(tier.price)}</span>
                            </div>
                        `).join("")}
                    </div>

                    <div>
                        <div class="pkg-inclusions-head">
                            <span class="pkg-inclusions-label">Package Inclusions</span>
                            <span class="pkg-inclusions-count">${inclusions.length} ${inclusions.length === 1 ? "item" : "items"}</span>
                        </div>
                        <ul class="pkg-inclusions-list">
                            ${inclusions.map((item) => `<li><i class="bi bi-check2"></i><span>${escapeHtml(item)}</span></li>`).join("")}
                        </ul>
                    </div>
                </div>

                <div class="pkg-card__footer">
                    <div class="pkg-card__actions-left">
                        <button class="action-btn action-btn--soft" type="button" data-package-action="edit" data-package-id="${escapeHtml(packageItem.id)}">
                            <i class="bi bi-pencil"></i>
                            <span>Edit</span>
                        </button>
                        <button class="action-btn action-btn--ghost" type="button" data-package-action="toggle" data-package-id="${escapeHtml(packageItem.id)}">
                            <i class="bi ${toggleIcon}"></i>
                            <span>${toggleLabel}</span>
                        </button>
                    </div>
                    <button class="action-btn action-btn--ghost pkg-btn-delete" type="button" data-package-action="delete" data-package-id="${escapeHtml(packageItem.id)}" aria-label="Delete ${escapeHtml(packageItem.name)}">
                        <i class="bi bi-trash3"></i>
                        <span>Delete</span>
                    </button>
                </div>
            </article>
        `;
    }

    function renderView() {
        const catalog = catalogApi.getCatalog();

        // Update filter chip counts
        const totalPerHead = catalog.filter((item) => item.group !== "celebration").length;
        const totalCelebration = catalog.filter((item) => item.group === "celebration").length;
        const totalHidden = catalog.filter((item) => item.status !== "active").length;

        if (filterCountAll) filterCountAll.textContent = String(catalog.length);
        if (filterCountPerHead) filterCountPerHead.textContent = String(totalPerHead);
        if (filterCountCelebration) filterCountCelebration.textContent = String(totalCelebration);
        if (filterCountHidden) filterCountHidden.textContent = String(totalHidden);

        filterButtons.forEach((button) => {
            const isSelected = button.dataset.packageFilter === activeFilter;
            button.classList.toggle("is-active", isSelected);
            button.setAttribute("aria-pressed", String(isSelected));
        });

        // Filter catalog
        const filtered = catalog.filter((item) => {
            if (activeFilter === "per-head" && item.group === "celebration") {
                return false;
            }
            if (activeFilter === "celebration" && item.group !== "celebration") {
                return false;
            }
            if (activeFilter === "inactive" && item.status === "active") {
                return false;
            }

            return true;
        });

        const perHeadItems = filtered.filter((item) => item.group !== "celebration");
        const celebrationItems = filtered.filter((item) => item.group === "celebration");
        const showPerHeadSection = activeFilter === "per-head" || perHeadItems.length > 0;
        const showCelebrationSection = activeFilter === "celebration" || celebrationItems.length > 0;

        if (perHeadGrid && perHeadGroup) {
            perHeadGrid.innerHTML = perHeadItems.map(renderPerHeadCard).join("");
            perHeadGroup.hidden = !showPerHeadSection;
            if (perHeadGroupCount) {
                perHeadGroupCount.textContent = `${perHeadItems.length} ${perHeadItems.length === 1 ? "package" : "packages"}`;
            }
        }

        if (celebrationGrid && celebrationGroup) {
            celebrationGrid.innerHTML = celebrationItems.map(renderCelebrationCard).join("");
            celebrationGroup.hidden = !showCelebrationSection;
            if (celebrationGroupCount) {
                celebrationGroupCount.textContent = `${celebrationItems.length} ${celebrationItems.length === 1 ? "package" : "packages"}`;
            }
        }

        if (emptyState) {
            emptyState.hidden = filtered.length > 0;
        }
    }

    // Event bindings
    addPackageButton?.addEventListener("click", () => {
        if (!isSavingCatalog) {
            const lockedGroup = (activeFilter === "per-head" || activeFilter === "celebration")
                ? activeFilter
                : "";
            openAddModal(lockedGroup);
        }
    });

    packagesSection.querySelectorAll("[data-add-package-group]").forEach((button) => {
        button.addEventListener("click", () => {
            if (!isSavingCatalog) {
                openAddModal(button.dataset.addPackageGroup || "");
            }
        });
    });

    groupRadioInputs.forEach((input) => {
        input.addEventListener("change", () => {
            setSelectedGroup(input.value);
        });
    });

    addPackageTierBtn?.addEventListener("click", () => {
        appendTierRow("", "");
        const lastInput = packageTierRows?.querySelector(".pkg-tier-row:last-child [data-tier-label]");
        lastInput?.focus();
    });

    packageTierRows?.addEventListener("click", (event) => {
        const removeBtn = event.target.closest("[data-remove-tier]");
        if (!removeBtn || removeBtn.disabled) {
            return;
        }
        removeBtn.closest(".pkg-tier-row")?.remove();
        syncTierRowRemoveButtons();
    });

    packageInclusionsField?.addEventListener("input", () => {
        updateInclusionCounter();
    });

    filterButtons.forEach((button) => {
        button.addEventListener("click", () => {
            activeFilter = button.dataset.packageFilter || "all";
            renderView();
        });
    });

    resetFiltersButton?.addEventListener("click", () => {
        activeFilter = "all";
        renderView();
    });

    editorModalEl?.addEventListener("shown.bs.modal", () => {
        packageNameField?.focus();
    });

    // Save package form submit
    packageForm?.addEventListener("submit", async (event) => {
        event.preventDefault();

        if (isSavingCatalog) {
            return;
        }

        showModalFeedback("");

        const group = getSelectedGroup();
        const name = packageNameField?.value.trim() || "";
        const inclusions = parseInclusions(packageInclusionsField?.value || "");

        if (!name) {
            showModalFeedback("Please enter a package name.");
            packageNameField?.focus();
            return;
        }

        let guestLabel = "";
        let rateLabel = "";
        let pricingTiers = [];

        if (group === "celebration") {
            const rows = Array.from(packageTierRows?.querySelectorAll(".pkg-tier-row") || []);
            const parsedTiers = rows.map((row) => ({
                label: row.querySelector("[data-tier-label]")?.value.trim() || "",
                price: row.querySelector("[data-tier-price]")?.value.trim() || ""
            })).filter((tier) => tier.label || tier.price);

            if (!parsedTiers.length) {
                showModalFeedback("Add at least one guest tier and price (example: 50pax and P50,000).");
                return;
            }

            const incompleteTier = parsedTiers.find((tier) => !tier.label || !tier.price);
            if (incompleteTier) {
                showModalFeedback("Please fill in both the guest count (e.g. 50pax) and price (e.g. P50,000) for every tier.");
                return;
            }

            pricingTiers = parsedTiers;
            guestLabel = parsedTiers.map((tier) => tier.label).join(" | ");
            rateLabel = parsedTiers.map((tier) => tier.price).join(" | ");
        } else {
            rateLabel = packageRateField?.value.trim() || "";
            guestLabel = packageGuestsField?.value.trim() || "";

            if (!rateLabel) {
                showModalFeedback("Please enter the rate per head (example: PHP 500/HEAD).");
                packageRateField?.focus();
                return;
            }
            if (!guestLabel) {
                showModalFeedback("Please enter the minimum guests (example: Minimum of 50 persons).");
                packageGuestsField?.focus();
                return;
            }

            pricingTiers = [{ label: guestLabel, price: rateLabel }];
        }

        if (!inclusions.length) {
            showModalFeedback("Add at least one menu item or inclusion (one per line).");
            packageInclusionsField?.focus();
            return;
        }

        const existingId = packageIdField?.value.trim() || "";
        const currentCatalog = catalogApi.getCatalog();
        const existingIndex = existingId
            ? currentCatalog.findIndex((item) => item.id === existingId)
            : -1;
        const existingPackage = existingIndex >= 0 ? currentCatalog[existingIndex] : null;
        const status = existingPackage?.status || "active";
        const nextId = buildUniqueId(name, existingId);

        const defaultDescription = group === "celebration"
            ? "Ideal for weddings, debuts, birthdays, anniversaries, and elegant family celebrations."
            : "Emarioh Rate for All Occasions";
        const description = existingPackage && existingPackage.group === group && existingPackage.description
            ? existingPackage.description
            : defaultDescription;

        const category = existingPackage && existingPackage.group === group && existingPackage.category
            ? existingPackage.category
            : (group === "celebration" ? "Wedding / Birthday" : "Per-Head");

        const tags = existingPackage && Array.isArray(existingPackage.tags) && existingPackage.tags.length
            ? existingPackage.tags
            : (group === "celebration"
                ? ["Complete styling", "Event-ready"]
                : [guestLabel, "All occasions"]);

        const downPaymentTiers = mapDownPaymentTiers(pricingTiers, existingPackage);

        const nextPackage = catalogApi.normalizePackage({
            ...(existingPackage || {}),
            id: nextId,
            group,
            status,
            name,
            category,
            guestLabel,
            rateLabel,
            description,
            tags,
            pricingTiers,
            downPaymentTiers,
            inclusions
        }, existingIndex >= 0 ? existingIndex : currentCatalog.length);

        const nextCatalog = [...currentCatalog];
        if (existingIndex >= 0) {
            nextCatalog.splice(existingIndex, 1, nextPackage);
        } else {
            nextCatalog.push(nextPackage);
        }

        try {
            setSavingState(true);
            showModalFeedback("Saving changes...", "info");
            await persistCatalogToServer(nextCatalog);
            editorModal?.hide();
            renderView();
            showCatalogFeedback(
                existingIndex >= 0
                    ? `"${name}" updated and synced to Public Page & Booking.`
                    : `"${name}" added and synced to Public Page & Booking.`,
                "success"
            );
        } catch (error) {
            showModalFeedback(error?.message || "Package could not be saved right now.", "error");
        } finally {
            setSavingState(false);
        }
    });

    // Card action delegation (Edit / Hide-Show / Delete)
    packagesSection.addEventListener("click", async (event) => {
        const actionButton = event.target.closest("[data-package-action]");

        if (!actionButton || isSavingCatalog) {
            return;
        }

        const packageId = actionButton.dataset.packageId;
        const currentCatalog = catalogApi.getCatalog();
        const packageItem = currentCatalog.find((item) => item.id === packageId);

        if (!packageItem) {
            return;
        }

        const action = actionButton.dataset.packageAction;

        if (action === "edit") {
            openEditModal(packageItem);
            return;
        }

        if (action === "toggle") {
            const nextStatus = packageItem.status === "active" ? "inactive" : "active";
            const nextCatalog = currentCatalog.map((item) => (
                item.id === packageId ? { ...item, status: nextStatus } : item
            ));

            try {
                setSavingState(true);
                await persistCatalogToServer(nextCatalog);
                renderView();
                showCatalogFeedback(
                    nextStatus === "active"
                        ? `"${packageItem.name}" is now visible on the Public Page.`
                        : `"${packageItem.name}" is now hidden from clients.`,
                    "success"
                );
            } catch (error) {
                showCatalogFeedback(error?.message || "Package visibility could not be updated.", "error");
            } finally {
                setSavingState(false);
            }
            return;
        }

        if (action === "delete") {
            if (currentCatalog.length <= 1) {
                showCatalogFeedback("At least one package must remain in the catalog.", "error");
                return;
            }
            openDeleteModal(packageItem);
        }
    });

    // Confirm delete modal button
    deleteConfirmButton?.addEventListener("click", async () => {
        if (!pendingDeletePackageId || isSavingCatalog) {
            return;
        }

        const currentCatalog = catalogApi.getCatalog();
        const targetPackage = currentCatalog.find((item) => item.id === pendingDeletePackageId);

        if (!targetPackage) {
            deleteModal?.hide();
            return;
        }

        const nextCatalog = currentCatalog.filter((item) => item.id !== pendingDeletePackageId);

        try {
            setSavingState(true);
            const savedCatalog = await persistCatalogToServer(nextCatalog);
            const wasArchived = savedCatalog.some((item) => item.id === pendingDeletePackageId);
            deleteModal?.hide();
            pendingDeletePackageId = "";
            renderView();

            showCatalogFeedback(
                wasArchived
                    ? `"${targetPackage.name}" has existing bookings, so it was safely marked as Hidden (Inactive).`
                    : `"${targetPackage.name}" has been deleted.`,
                "success"
            );
        } catch (error) {
            deleteModal?.hide();
            showCatalogFeedback(error?.message || "Package could not be deleted right now.", "error");
        } finally {
            setSavingState(false);
        }
    });

    window.addEventListener(catalogApi.PACKAGE_CHANGE_EVENT, () => {
        renderView();
    });

    renderView();
});
