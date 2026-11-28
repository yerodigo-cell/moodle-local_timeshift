// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * TimeShift Lite (local_timeshift)
 *
 * @copyright   2026 EduPlugins Studio
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define(['jquery', 'core/config', 'core/notification', 'core/str', 'core/ajax', 'core/sortable_list'],
    function($, config, Notification, str, Ajax, SortableList) {

    /**
     * Escapes HTML special characters to prevent DOM XSS in HTML modal sinks.
     *
     * @param {String} value Raw text value
     * @returns {String} HTML-escaped string
     */
    function escapeHtml(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    /**
     * Zero-pads a number to two digits.
     *
     * @param {Number} num Integer to pad
     * @returns {String} Two-digit string
     */
    function pad2(num) {
        return num < 10 ? '0' + num : String(num);
    }

    var init = function(courseid) {
        var strSingular = '';
        var strPlural = '';
        var strSaving = 'Saving...';
        var strErrorUpdate = 'Error updating database records.';
        var strConfirmDiscard = 'Confirm discard';
        var strDiscardWarning = 'Are you sure you want to discard all unsaved changes?';
        var strDiscard = 'Discard';
        var strCancel = 'Cancel';
        var strCoreConfirm = 'Confirm';
        var strCoreChangesMade = 'You have made changes. Are you sure you want to navigate away and lose your changes?';
        var strCoreYes = 'Yes';
        var hasUnsavedChanges = false;
        var pendingReorders = [];

        // Fetch strings for the UI.
        str.get_strings([
            {key: 'activitiesselected_singular', component: 'local_timeshift'},
            {key: 'activitiesselected_plural', component: 'local_timeshift'},
            {key: 'saving', component: 'local_timeshift'},
            {key: 'errorupdate', component: 'local_timeshift'},
            {key: 'confirmdiscard', component: 'local_timeshift'},
            {key: 'discardchangeswarning', component: 'local_timeshift'},
            {key: 'discard', component: 'local_timeshift'},
            {key: 'cancel', component: 'local_timeshift'},
            {key: 'confirm', component: 'core'},
            {key: 'changesmadereallygoaway', component: 'core'},
            {key: 'yes', component: 'core'}
        ]).done(function(strings) {
            strSingular = strings[0];
            strPlural = strings[1];
            strSaving = strings[2];
            strErrorUpdate = strings[3];
            strConfirmDiscard = strings[4];
            strDiscardWarning = strings[5];
            strDiscard = strings[6];
            strCancel = strings[7];
            strCoreConfirm = strings[8];
            strCoreChangesMade = strings[9];
            strCoreYes = strings[10];
        });

        // Warn users if they try to close the tab or use the back button with unsaved edits.
        $(window).on('beforeunload', function(e) {
            if (hasUnsavedChanges) {
                e.preventDefault();
                e.returnValue = strCoreChangesMade || 'You have unsaved changes.';
                return e.returnValue;
            }
            return undefined;
        });

        // Intercept real HTTP(S) navigation links when unsaved changes exist.
        document.addEventListener('click', function(e) {
            if (!hasUnsavedChanges) {
                return;
            }
            var link = e.target.closest('a');
            if (!link) {
                return;
            }
            var hrefAttr = link.getAttribute('href');
            var targetAttr = link.getAttribute('target');
            var trimmedHref = hrefAttr ? hrefAttr.trim() : '';
            if (
                !trimmedHref ||
                trimmedHref.startsWith('#') ||
                targetAttr === '_blank' ||
                link.hasAttribute('data-toggle') ||
                link.hasAttribute('data-bs-toggle')
            ) {
                return;
            }

            var parsedUrl = null;
            try {
                parsedUrl = new URL(link.href, window.location.origin);
            } catch (urlErr) {
                return;
            }
            if (!parsedUrl || (parsedUrl.protocol !== 'http:' && parsedUrl.protocol !== 'https:')) {
                return;
            }

            e.preventDefault();
            e.stopPropagation();

            Notification.saveCancel(
                strCoreConfirm,
                strCoreChangesMade,
                strCoreYes,
                function() {
                    hasUnsavedChanges = false;
                    clearDirtyState();
                    window.location.href = parsedUrl.href;
                },
                function() {
                    // Cancelled, do nothing.
                }
            );
        }, true);

        /**
         * Clears the dirty state flags and unbinds beforeunload.
         */
        function clearDirtyState() {
            hasUnsavedChanges = false;
            window.onbeforeunload = null;
            $(window).off('beforeunload');
        }

        /**
         * Reloads the page without triggering the unsaved changes prompt.
         */
        function reloadWithoutPrompt() {
            clearDirtyState();
            window.location.reload();
        }

        /**
         * Updates modified state for a field by comparing against its initial defaultValue.
         *
         * @param {HTMLElement} field Input element
         */
        function syncFieldModifiedState(field) {
            if (!field) {
                return;
            }
            var $field = $(field);
            var td = $field.closest('td');
            var isChanged = $field.val() !== $field.prop('defaultValue');
            if (td.length) {
                td.toggleClass('td-modified', isChanged);
            }
            hasUnsavedChanges = ($('#timeshift-table .td-modified').length > 0 || pendingReorders.length > 0);
            if (hasUnsavedChanges) {
                $('#floating-save-container').show();
            }
        }

        // Attach listener to all editable fields.
        $('.field-name, .field-status, .field-allowfrom, .field-duedate, .field-cutoffdate').on('change input', function() {
            syncFieldModifiedState(this);
            validateRowDates($(this).closest('tr'));
        });

        /**
         * Validates dates within a row and highlights chronological conflicts.
         *
         * @param {jQuery} row The table row element
         */
        function validateRowDates(row) {
            var allowInput = row.find('.field-allowfrom');
            var dueInput = row.find('.field-duedate');
            var cutoffInput = row.find('.field-cutoffdate');

            var allowDate = allowInput.length && allowInput.val() ? new Date(allowInput.val()).getTime() : null;
            var dueDate = dueInput.length && dueInput.val() ? new Date(dueInput.val()).getTime() : null;
            var cutoffDate = cutoffInput.length && cutoffInput.val() ? new Date(cutoffInput.val()).getTime() : null;

            allowInput.removeClass('is-invalid').removeAttr('title');
            dueInput.removeClass('is-invalid').removeAttr('title');
            cutoffInput.removeClass('is-invalid').removeAttr('title');

            if (allowDate && dueDate && allowDate > dueDate) {
                allowInput.addClass('is-invalid').attr('title', 'Open date cannot be after due date');
                dueInput.addClass('is-invalid').attr('title', 'Due date cannot be before open date');
            }

            if (dueDate && cutoffDate && dueDate > cutoffDate) {
                dueInput.addClass('is-invalid').attr('title', 'Due date cannot be after cutoff date');
                cutoffInput.addClass('is-invalid').attr('title', 'Cutoff date cannot be before due date');
            }

            if (allowDate && cutoffDate && allowDate > cutoffDate) {
                allowInput.addClass('is-invalid').attr('title', 'Open date cannot be after cutoff date');
                cutoffInput.addClass('is-invalid').attr('title', 'Cutoff date cannot be before open date');
            }

            if ($('#timeshift-table .is-invalid').length > 0) {
                $('.btn-action-save').prop('disabled', true);
            } else {
                $('.btn-action-save').prop('disabled', false);
            }
        }

        // Run validation on all rows at startup to catch any pre-existing conflicts.
        $('#timeshift-table tbody tr.timeshift-activity-row').each(function() {
            validateRowDates($(this));
        });

        /**
         * Apply search and type filters.
         */
        function applyFilters() {
            var nameQuery = $('#filter-name').val() ? $('#filter-name').val().toLowerCase() : '';
            var typeQuery = $('#filter-type').length ? $('#filter-type').val().toLowerCase() : '';
            var activityRows = $('#timeshift-table tbody tr.timeshift-activity-row');

            if (nameQuery !== '' || typeQuery !== '') {
                $('#btn-clear-filters').css('display', 'flex');
            } else {
                $('#btn-clear-filters').hide();
            }

            var visibleCount = 0;

            activityRows.each(function() {
                var row = $(this);
                var modname = row.data('modname') || '';
                modname = modname.toLowerCase();
                var name = row.find('.field-name').val() ? row.find('.field-name').val().toLowerCase() : '';

                var matchName = name.indexOf(nameQuery) > -1;
                var matchType = typeQuery === '' || modname === typeQuery;

                if (matchName && matchType) {
                    row.show();
                    visibleCount++;
                } else {
                    row.hide();
                }
            });

            $('#total-activities-count').text(visibleCount);
            updateSelectionState();
        }

        $('#filter-name').on('input', applyFilters);
        $('#filter-type').on('change', applyFilters);

        $('#btn-clear-filters').on('click', function() {
            $('#filter-name').val('');
            if ($('#filter-type').length) {
                $('#filter-type').val('');
            }
            applyFilters();
        });

        /**
         * Update bulk selection toolbar state.
         */
        function updateSelectionState() {
            var selectedCount = 0;
            var visibleCount = 0;
            var visibleSelectedCount = 0;

            $('.row-checkbox').each(function() {
                var cb = $(this);
                var row = cb.closest('tr');
                if (row.css('display') !== 'none') {
                    visibleCount++;
                    if (cb.prop('checked')) {
                        selectedCount++;
                        visibleSelectedCount++;
                    }
                } else if (cb.prop('checked')) {
                    selectedCount++;
                }
            });

            var selectAll = $('#select-all-checkbox');
            if (selectAll.length) {
                selectAll.prop('checked', (visibleCount > 0 && visibleSelectedCount === visibleCount));
                selectAll.prop('indeterminate', (visibleSelectedCount > 0 && visibleSelectedCount < visibleCount));
            }

            if (selectedCount > 0) {
                $('#bulk-actions-toolbar').css('display', 'flex');
                var text = selectedCount === 1 ? strSingular : strPlural;
                $('#selected-count').text(selectedCount + text);
            } else {
                $('#bulk-actions-toolbar').hide();
            }
        }

        $('#select-all-checkbox').on('change', function() {
            var isChecked = $(this).prop('checked');
            $('.row-checkbox').each(function() {
                var cb = $(this);
                var row = cb.closest('tr');
                if (row.css('display') !== 'none') {
                    cb.prop('checked', isChecked);
                }
            });
            updateSelectionState();
        });

        $('.row-checkbox').on('change', updateSelectionState);

        $('#btn-clear-selection').on('click', function() {
            $('.row-checkbox').prop('checked', false);
            updateSelectionState();
        });

        // Discard Changes Handler.
        $('.btn-action-discard').on('click', function() {
            Notification.confirm(
                strConfirmDiscard,
                strDiscardWarning,
                strDiscard,
                strCancel,
                function() {
                    hasUnsavedChanges = false;
                    reloadWithoutPrompt();
                }
            );
        });

        // Save Changes Handler: sends only modified fields of modified rows.
        $('.btn-action-save').on('click', function() {
            var btnSaveNodes = $('.btn-action-save');
            btnSaveNodes.prop('disabled', true);
            var originalText = btnSaveNodes.first().text();

            if ($('#timeshift-table .is-invalid').length > 0) {
                btnSaveNodes.prop('disabled', true).text(originalText);
                if (Notification && Notification.alert) {
                    Notification.alert('Validation Error', 'Please fix the highlighted date conflicts before saving.', strCancel);
                }
                return;
            }

            var updates = [];

            $('#timeshift-table tbody tr.timeshift-activity-row').each(function() {
                var row = $(this);
                var cmid = parseInt(row.attr('data-cmid'), 10);
                if (!cmid || isNaN(cmid)) {
                    return;
                }

                var nameField = row.find('.field-name');
                var allowField = row.find('.field-allowfrom');
                var dueField = row.find('.field-duedate');
                var cutoffField = row.find('.field-cutoffdate');

                var rowUpdate = {cmid: cmid};
                var rowChanged = false;

                if (nameField.length && nameField.val() !== nameField.prop('defaultValue')) {
                    rowUpdate.newname = nameField.val() || '';
                    rowChanged = true;
                }
                if (allowField.length && !allowField.prop('disabled') && allowField.val() !== allowField.prop('defaultValue')) {
                    rowUpdate.allowfromlocal = allowField.val() || '';
                    rowChanged = true;
                }
                if (dueField.length && !dueField.prop('disabled') && dueField.val() !== dueField.prop('defaultValue')) {
                    rowUpdate.duelocal = dueField.val() || '';
                    rowChanged = true;
                }
                if (cutoffField.length && !cutoffField.prop('disabled') && cutoffField.val() !== cutoffField.prop('defaultValue')) {
                    rowUpdate.cutofflocal = cutoffField.val() || '';
                    rowChanged = true;
                }

                if (rowChanged) {
                    updates.push(rowUpdate);
                }
            });

            if (updates.length === 0 && pendingReorders.length === 0) {
                btnSaveNodes.prop('disabled', false).text(originalText);
                reloadWithoutPrompt();
                return;
            }

            btnSaveNodes.text(strSaving);

            var promises;
            try {
                promises = Ajax.call([{
                    methodname: 'local_timeshift_update_activities',
                    args: {
                        courseid: courseid,
                        updates: updates,
                        reorders: pendingReorders
                    }
                }]);
            } catch (err) {
                btnSaveNodes.prop('disabled', false).text(originalText);
                return;
            }

            promises[0].done(function(response) {
                if (response && response.success) {
                    hasUnsavedChanges = false;
                    reloadWithoutPrompt();
                } else {
                    var msg = (response && response.message) ? escapeHtml(response.message) : escapeHtml(strErrorUpdate);
                    btnSaveNodes.prop('disabled', false).text(originalText);
                    if (Notification && Notification.alert) {
                        Notification.alert(escapeHtml(strErrorUpdate), msg, strCancel);
                    }
                }
            }).fail(function(ex) {
                btnSaveNodes.prop('disabled', false).text(originalText);
                if (Notification && Notification.exception) {
                    try {
                        Notification.exception(ex);
                    } catch (e) {
                        // Ignore secondary notification errors.
                    }
                }
            });
        });

        // Find & Replace Handler.
        $('#btn-apply-findreplace').on('click', function() {
            var findText = $('#fr-find-input').val();
            var replaceText = $('#fr-replace-input').val();

            if (findText === '') {
                closeModal('#findReplaceModal');
                return;
            }

            var regex = new RegExp(findText.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'g');

            $('#timeshift-table tbody tr.timeshift-activity-row').each(function() {
                var row = $(this);
                var cb = row.find('.row-checkbox');
                if (cb.length && cb.prop('checked')) {
                    var nameInput = row.find('.field-name');
                    if (nameInput.length) {
                        var oldVal = nameInput.val();
                        var newVal = oldVal.replace(regex, function() {
                            return replaceText;
                        });
                        if (oldVal !== newVal) {
                            nameInput.val(newVal);
                            syncFieldModifiedState(nameInput[0]);
                        }
                    }
                }
            });

            closeModal('#findReplaceModal');
        });

        // Bulk Shift Dates Handler.
        $('#btn-apply-shift').on('click', function() {
            var days = parseInt($('#shift-days-input').val(), 10);
            if (isNaN(days) || days === 0) {
                closeModal('#shiftDatesModal');
                return;
            }

            $('#timeshift-table tbody tr.timeshift-activity-row').each(function() {
                var row = $(this);
                var cb = row.find('.row-checkbox');

                if (cb.length && !cb.prop('checked')) {
                    return;
                }

                var allowField = row.find('.field-allowfrom');
                var dueField = row.find('.field-duedate');
                var cutoffField = row.find('.field-cutoffdate');

                if (!allowField.prop('disabled') && allowField.val()) {
                    var d1 = new Date(allowField.val());
                    d1.setDate(d1.getDate() + days);
                    allowField.val(formatDateForInput(d1));
                    syncFieldModifiedState(allowField[0]);
                }

                if (!dueField.prop('disabled') && dueField.val()) {
                    var d2 = new Date(dueField.val());
                    d2.setDate(d2.getDate() + days);
                    dueField.val(formatDateForInput(d2));
                    syncFieldModifiedState(dueField[0]);
                }

                if (cutoffField.length && !cutoffField.prop('disabled') && cutoffField.val()) {
                    var d3 = new Date(cutoffField.val());
                    d3.setDate(d3.getDate() + days);
                    cutoffField.val(formatDateForInput(d3));
                    syncFieldModifiedState(cutoffField[0]);
                }

                validateRowDates(row);
            });

            closeModal('#shiftDatesModal');
        });

        /**
         * Close modal by selector.
         *
         * @param {String} selector Modal CSS selector
         */
        function closeModal(selector) {
            var modalSelector = selector || '.modal';
            var closeBtns = $(modalSelector + ' [data-dismiss="modal"], ' + modalSelector + ' [data-bs-dismiss="modal"]');
            if (closeBtns.length > 0) {
                closeBtns.first().trigger('click');
            } else {
                $(modalSelector).modal('hide');
            }
        }

        /**
         * Formats a Date object as YYYY-MM-DDTHH:mm preserving wall-clock time across DST changes.
         *
         * @param {Date} dateObj Date instance
         * @returns {String} Local ISO datetime string
         */
        function formatDateForInput(dateObj) {
            return dateObj.getFullYear() + '-' +
                pad2(dateObj.getMonth() + 1) + '-' +
                pad2(dateObj.getDate()) + 'T' +
                pad2(dateObj.getHours()) + ':' +
                pad2(dateObj.getMinutes());
        }

        /**
         * Checks whether any table filter is currently active.
         *
         * @returns {Boolean} True if filtered
         */
        function hasActiveFilter() {
            var fName = document.getElementById('filter-name');
            var fType = document.getElementById('filter-type');
            return Boolean((fName && fName.value !== '') || (fType && fType.value !== ''));
        }

        /**
         * Reverts a dropped row back to its original DOM position.
         *
         * @param {jQuery} $item Dropped jQuery row element
         * @param {Object} info SortableList drop event info
         */
        function revertDroppedItem($item, info) {
            if (info.sourceNextElement && info.sourceNextElement.length) {
                $item.insertBefore(info.sourceNextElement);
            } else if (info.sourceList && info.sourceList.length) {
                info.sourceList.append($item);
            }
        }

        /**
         * Computes destination reorder coordinates from adjacent sibling rows.
         *
         * @param {HTMLElement} item Dropped table row element
         * @returns {Object|null} Reorder target descriptor or null if invalid
         */
        function resolveDropDestination(item) {
            var prevRow = item.previousElementSibling;
            var nextRow = item.nextElementSibling;
            if (!prevRow) {
                return null;
            }

            var targetcmid = 0;
            var beforecmid = 0;
            var targetsectionnum = -1;

            if (nextRow && nextRow.classList.contains('timeshift-activity-row')) {
                beforecmid = parseInt(nextRow.dataset.cmid, 10) || 0;
            } else if (prevRow.classList.contains('timeshift-activity-row')) {
                targetcmid = parseInt(prevRow.dataset.cmid, 10) || 0;
            } else if (prevRow.classList.contains('timeshift-section-header')) {
                var parsedSecNum = parseInt(prevRow.dataset.sectionnum, 10);
                targetsectionnum = isNaN(parsedSecNum) ? -1 : parsedSecNum;
            }

            if (beforecmid === 0 && targetcmid === 0 && targetsectionnum < 0) {
                return null;
            }

            return {
                beforecmid: beforecmid,
                targetcmid: targetcmid,
                targetsectionnum: targetsectionnum
            };
        }

        /**
         * Highlights a row after a valid drag-and-drop reorder and shows the save bar.
         *
         * @param {HTMLElement} item Reordered table row element
         */
        function markRowReordered(item) {
            var floatingBtn = document.getElementById('floating-save-container');
            if (floatingBtn) {
                floatingBtn.style.display = 'block';
            }

            var dragCell = item.querySelector('.drag-handle-cell');
            if (dragCell) {
                dragCell.classList.add('td-modified');
            }

            item.style.transition = 'background-color 0.5s';
            item.style.backgroundColor = '#e8f5e9';
            setTimeout(function() {
                item.style.backgroundColor = '';
            }, 1000);
        }

        // Drag and Drop Logic using Moodle's core/sortable_list.
        var tableBody = document.querySelector('#timeshift-table tbody');
        if (tableBody) {
            var blockDragIfFiltered = function(e) {
                var handle = e.target && e.target.closest ? e.target.closest('.drag-handle') : null;
                if (!handle) {
                    return;
                }
                if (hasActiveFilter()) {
                    e.preventDefault();
                    e.stopPropagation();
                    if (Notification && Notification.alert) {
                        Notification.alert(
                            'Notice',
                            'Drag and drop reordering is disabled while filters are active. Please clear filters first.',
                            'OK'
                        );
                    }
                }
            };
            tableBody.addEventListener('mousedown', blockDragIfFiltered, true);
            tableBody.addEventListener('touchstart', blockDragIfFiltered, true);

            var $tableBody = $(tableBody);
            var sortableList = new SortableList($tableBody, {
                moveHandlerSelector: '.drag-handle',
                isHorizontal: false
            });
            sortableList.getElementName = function(element) {
                var nameInput = element.find('.field-name');
                var label = nameInput.length ? (nameInput.val() || '') : element.text().trim();
                return $.Deferred().resolve(escapeHtml(label));
            };

            $tableBody.on(SortableList.EVENTS.DROP, function(evt, info) {
                if (!info || !info.positionChanged || !info.element || !info.element.length) {
                    return;
                }
                var $item = info.element;
                var item = $item[0];

                if (!item.classList.contains('timeshift-activity-row')) {
                    revertDroppedItem($item, info);
                    return;
                }

                if (hasActiveFilter()) {
                    revertDroppedItem($item, info);
                    if (Notification && Notification.alert) {
                        Notification.alert(
                            'Notice',
                            'Drag and drop reordering is disabled while filters are active. Please clear filters first.',
                            'OK'
                        );
                    }
                    return;
                }

                var cmid = parseInt(item.dataset.cmid, 10);
                var destination = cmid ? resolveDropDestination(item) : null;
                if (!destination) {
                    revertDroppedItem($item, info);
                    return;
                }

                pendingReorders.push({
                    cmid: cmid,
                    beforecmid: destination.beforecmid,
                    targetcmid: destination.targetcmid,
                    targetsectionnum: destination.targetsectionnum
                });

                hasUnsavedChanges = true;
                markRowReordered(item);
            });
        }
    };

    return {
        init: init
    };
});
