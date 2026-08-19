(function () {
    const themeToggle = document.getElementById('theme_toggle');

    if (themeToggle) {
        themeToggle.addEventListener('click', () => {
            const current = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
            const next = current === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', next);
            try {
                localStorage.setItem('theme', next);
            } catch (e) {}
        });
    }
}());

(function () {
    const DAY_START_MINUTES = 7 * 60;
    const DAY_END_MINUTES = 17 * 60;
    const SLOT_STEP_MINUTES = 30;
    const DEFAULT_DURATION_MINUTES = 60;

    const modal = document.getElementById('reservation_modal');
    const modalTitle = document.getElementById('modal_title');
    const slotInfo = document.getElementById('modal_slot_info');
    const privateNote = document.getElementById('modal_private_note');
    const dateInput = document.getElementById('reservation_date');
    const startTimeSelect = document.getElementById('start_time');
    const endTimeSelect = document.getElementById('end_time');
    const descriptionInput = document.getElementById('description');
    const agendaInput = document.getElementById('agenda');
    const committeeInput = document.getElementById('committee');
    const userNameInput = document.getElementById('user_full_name');
    const officeInput = document.getElementById('office');
    const roomSelect = document.getElementById('room');
    const defaultRoom = roomSelect ? roomSelect.value : '';
    const reserveButton = document.getElementById('reserve_button');
    const editReservationIdInput = document.getElementById('edit_reservation_id');
    const cancelForm = document.getElementById('cancel_form');
    const reservationIdInput = document.getElementById('reservation_id');
    const reservationForm = document.getElementById('reservation_form');
    const changeDateBtn = document.getElementById('change_date_btn');
    const changeDateForm = document.getElementById('change_date_form');
    const changeDateBackBtn = document.getElementById('change_date_back_btn');
    const changeDateReservationIdInput = document.getElementById('change_date_reservation_id');
    const newReservationDateInput = document.getElementById('new_reservation_date');
    const changeStartTimeSelect = document.getElementById('change_start_time');
    const changeEndTimeSelect = document.getElementById('change_end_time');
    const defaultUserName = userNameInput ? userNameInput.value : '';
    let lastOffice = officeInput ? officeInput.value : '';
    const repeatOption = document.getElementById('repeat_option');
    const repeatEnabledInput = document.getElementById('repeat_enabled');
    const repeatCountRow = document.getElementById('repeat_count_row');
    const repeatWeeksInput = document.getElementById('repeat_weeks');
    const isPrivateInput = document.getElementById('is_private');
    const inviteesList = document.getElementById('invitees_list');
    const inviteeNameInput = document.getElementById('invitee_name_input');
    const inviteeAddBtn = document.getElementById('invitee_add_btn');
    const inviteeAddRow = document.getElementById('invitee_add_row');
    const notifySmsInput = document.getElementById('notify_sms');

    if (repeatEnabledInput && repeatCountRow) {
        repeatEnabledInput.addEventListener('change', () => {
            repeatCountRow.hidden = !repeatEnabledInput.checked;
        });
    }

    // The "invited people" list is built up client-side (one entry at a
    // time, each an {name, mobile} pair) and submitted as parallel
    // invitees[] / invitee_mobiles[] hidden inputs — there's no separate
    // save step, it just rides along with the reservation form's normal
    // submit. The mobile number is filled in automatically when the name
    // was picked from a suggestion (SQL Server employee directory or the
    // local added_users list); typed free-text names simply have no number.
    let inviteeNames = [];

    // name -> mobile, built up from whatever search results have been
    // shown so far, so addInviteeFromInput() can look up the number for
    // whatever the person just typed/picked.
    let inviteeMobileMap = {};

    function renderInvitees(readOnly) {
        if (!inviteesList) {
            return;
        }
        inviteesList.innerHTML = '';

        if (!inviteeNames.length) {
            const empty = document.createElement('li');
            empty.className = 'invitees-empty';
            empty.textContent = 'کسی هنوز اضافه نشده است.';
            inviteesList.appendChild(empty);
        }

        inviteeNames.forEach((invitee, index) => {
            const item = document.createElement('li');
            item.className = 'invitees-list-item';

            const nameSpan = document.createElement('span');
            nameSpan.textContent = invitee.mobile ? (invitee.name + ' (' + invitee.mobile + ')') : invitee.name;
            item.appendChild(nameSpan);

            const hiddenName = document.createElement('input');
            hiddenName.type = 'hidden';
            hiddenName.name = 'invitees[]';
            hiddenName.value = invitee.name;
            item.appendChild(hiddenName);

            const hiddenMobile = document.createElement('input');
            hiddenMobile.type = 'hidden';
            hiddenMobile.name = 'invitee_mobiles[]';
            hiddenMobile.value = invitee.mobile || '';
            item.appendChild(hiddenMobile);

            if (!readOnly) {
                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'invitee-remove-btn';
                removeBtn.setAttribute('aria-label', 'حذف ' + invitee.name);
                removeBtn.textContent = '×';
                removeBtn.addEventListener('click', () => {
                    inviteeNames.splice(index, 1);
                    renderInvitees(readOnly);
                });
                item.appendChild(removeBtn);
            }

            inviteesList.appendChild(item);
        });
    }

    function addInviteeFromInput() {
        if (!inviteeNameInput) {
            return;
        }
        const name = inviteeNameInput.value.trim();
        if (!name) {
            return;
        }
        inviteeNames.push({ name: name, mobile: inviteeMobileMap[name] || '' });
        inviteeNameInput.value = '';
        renderInvitees(false);
        inviteeNameInput.focus();
    }

    if (inviteeAddBtn) {
        inviteeAddBtn.addEventListener('click', addInviteeFromInput);
    }
    if (inviteeNameInput) {
        inviteeNameInput.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                addInviteeFromInput();
            }
        });
    }

    // Autocomplete suggestions for the invitee name field, merged from two
    // sources: the SQL Server employee directory (employee_directory_search.php
    // — real name + mobile from the company's HR database) and the local
    // added_users list (names typed into this field on past reservations,
    // added_users_search.php). Debounced so it doesn't fire a request per
    // keystroke.
    const inviteeSuggestions = document.getElementById('invitee_suggestions');
    let inviteeSuggestTimer = null;

    function addSuggestionOptions(list) {
        (Array.isArray(list) ? list : []).forEach((item) => {
            const name = item && item.full_name ? String(item.full_name) : '';
            if (!name) {
                return;
            }
            if (item.mobile) {
                inviteeMobileMap[name] = String(item.mobile);
            }
            const alreadyListed = Array.prototype.some.call(
                inviteeSuggestions.options,
                (option) => option.value === name
            );
            if (!alreadyListed) {
                const option = document.createElement('option');
                option.value = name;
                inviteeSuggestions.appendChild(option);
            }
        });
    }

    if (inviteeNameInput && inviteeSuggestions) {
        inviteeNameInput.addEventListener('input', () => {
            const query = inviteeNameInput.value.trim();

            if (inviteeSuggestTimer) {
                clearTimeout(inviteeSuggestTimer);
            }

            if (query.length < 2) {
                inviteeSuggestions.innerHTML = '';
                return;
            }

            inviteeSuggestTimer = setTimeout(() => {
                inviteeSuggestions.innerHTML = '';
                Promise.all([
                    fetch('employee_directory_search.php?q=' + encodeURIComponent(query))
                        .then((response) => (response.ok ? response.json() : []))
                        .catch(() => []),
                    fetch('added_users_search.php?q=' + encodeURIComponent(query))
                        .then((response) => (response.ok ? response.json() : []))
                        .catch(() => []),
                ]).then(([employees, locals]) => {
                    addSuggestionOptions(employees);
                    addSuggestionOptions(locals);
                });
            }, 250);
        });
    }

    function setInviteesReadOnly(readOnly) {
        if (inviteeAddRow) {
            inviteeAddRow.hidden = readOnly;
        }
        renderInvitees(readOnly);
    }

    // Pages such as calendar-overview.php include this script for the
    // theme toggle only and don't render the reservation modal — bail out
    // before touching modal-only elements so we don't throw on `modal`
    // being null and silently break other listeners below.
    if (!modal) {
        return;
    }

    if (officeInput) {
        officeInput.addEventListener('input', () => {
            lastOffice = officeInput.value;
        });
    }

    // When an admin flips this checkbox while viewing someone else's
    // reservation, the rest of the form is read-only and there's no
    // submit button to save it through — so persist the change right
    // away via AJAX instead. When the reservation belongs to the person
    // viewing it (or it's a brand-new one), the checkbox just rides
    // along with the normal form submit like every other field, so this
    // handler does nothing in that case.
    if (notifySmsInput) {
        notifySmsInput.addEventListener('change', () => {
            if (notifySmsInput.disabled) {
                return;
            }
            if (reserveButton && !reserveButton.hidden) {
                return;
            }
            const reservationId = editReservationIdInput ? editReservationIdInput.value : '';
            if (!reservationId) {
                return;
            }
            const previousChecked = !notifySmsInput.checked;
            const body = new URLSearchParams();
            body.set('reservation_id', reservationId);
            body.set('notify_sms', notifySmsInput.checked ? '1' : '0');

            fetch('toggle_reservation_sms.php', { method: 'POST', body })
                .then((response) => response.json())
                .then((data) => {
                    if (data && data.ok) {
                        const bar = document.querySelector('.reservation-bar[data-reservation-id="' + reservationId + '"]');
                        if (bar) {
                            bar.dataset.notifySms = notifySmsInput.checked ? '1' : '0';
                        }
                        if (window.showToast) {
                            window.showToast(
                                notifySmsInput.checked ? 'ارسال پیامک برای این رزرو فعال شد.' : 'ارسال پیامک برای این رزرو غیرفعال شد.',
                                'success'
                            );
                        }
                    } else {
                        notifySmsInput.checked = previousChecked;
                        if (window.showToast) {
                            window.showToast('خطا در ذخیره تنظیم پیامک.', 'error');
                        }
                    }
                })
                .catch(() => {
                    notifySmsInput.checked = previousChecked;
                    if (window.showToast) {
                        window.showToast('خطا در ذخیره تنظیم پیامک.', 'error');
                    }
                });
        });
    }

    function minutesToTime(minutes) {
        const h = Math.floor(minutes / 60);
        const m = minutes % 60;
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
    }

    function clampMinutes(minutes) {
        return Math.min(DAY_END_MINUTES, Math.max(DAY_START_MINUTES, minutes));
    }

    function roundToStep(minutes) {
        return Math.round(minutes / SLOT_STEP_MINUTES) * SLOT_STEP_MINUTES;
    }

    function openCreateModal(timeline, startMinutes) {
        let start = clampMinutes(roundToStep(startMinutes));
        let end = clampMinutes(start + DEFAULT_DURATION_MINUTES);
        if (end <= start) {
            start = clampMinutes(end - SLOT_STEP_MINUTES);
        }

        dateInput.value = timeline.dataset.date;
        editReservationIdInput.value = '';
        slotInfo.textContent = `${timeline.dataset.day}, ${timeline.dataset.displayDate}`;

        startTimeSelect.value = minutesToTime(start);
        endTimeSelect.value = minutesToTime(end);
        descriptionInput.value = '';
        descriptionInput.disabled = false;
        if (agendaInput) {
            agendaInput.value = '';
            agendaInput.disabled = false;
        }
        if (committeeInput) {
            committeeInput.value = '';
            committeeInput.disabled = false;
        }
        userNameInput.value = defaultUserName;
        userNameInput.disabled = false;

        if (officeInput) {
            officeInput.value = lastOffice;
            officeInput.disabled = false;
        }

        if (roomSelect) {
            roomSelect.value = defaultRoom;
            roomSelect.disabled = false;
        }

        if (isPrivateInput) {
            isPrivateInput.checked = false;
            isPrivateInput.disabled = false;
        }
        if (privateNote) {
            privateNote.hidden = true;
        }
        if (notifySmsInput) {
            notifySmsInput.checked = false;
            notifySmsInput.disabled = false;
        }
        inviteeNames = [];
        setInviteesReadOnly(false);

        modalTitle.textContent = 'رزرو اتاق جلسات';
        reserveButton.textContent = 'ذخیره رزرو';
        reserveButton.hidden = false;

        if (cancelForm) {
            cancelForm.hidden = true;
        }
        if (changeDateBtn) {
            changeDateBtn.hidden = true;
        }
        showReservationForm();

        if (repeatOption) {
            repeatOption.hidden = false;
        }
        if (repeatEnabledInput) {
            repeatEnabledInput.checked = false;
            repeatEnabledInput.disabled = false;
        }
        if (repeatCountRow) {
            repeatCountRow.hidden = true;
        }
        if (repeatWeeksInput) {
            repeatWeeksInput.value = '4';
        }

        modal.hidden = false;
        descriptionInput.focus();
    }

    // Toggle between the full edit form and the date-only form inside the
    // same modal — only one of the two is ever shown at a time.
    function showReservationForm() {
        if (reservationForm) {
            reservationForm.hidden = false;
        }
        if (changeDateForm) {
            changeDateForm.hidden = true;
        }
    }

    function showChangeDateForm() {
        if (!changeDateForm || !reservationForm) {
            return;
        }
        changeDateReservationIdInput.value = editReservationIdInput.value || '';
        newReservationDateInput.value = dateInput.value || '';
        if (changeStartTimeSelect && changeEndTimeSelect) {
            changeStartTimeSelect.value = startTimeSelect.value || '';
            changeEndTimeSelect.value = endTimeSelect.value || '';
        }
        reservationForm.hidden = true;
        if (cancelForm) {
            cancelForm.hidden = true;
        }
        changeDateForm.hidden = false;
        newReservationDateInput.focus();
    }

    function openBarModal(bar, timeline) {
        const canManage = bar.dataset.canManage === '1';
        const canCancel = bar.dataset.canCancel === '1';

        dateInput.value = timeline.dataset.date;
        editReservationIdInput.value = bar.dataset.reservationId || '';
        slotInfo.textContent = `${timeline.dataset.day}, ${timeline.dataset.displayDate}`;

        startTimeSelect.value = bar.dataset.start;
        endTimeSelect.value = bar.dataset.end;
        descriptionInput.value = bar.dataset.description || '';
        if (agendaInput) {
            agendaInput.value = bar.dataset.agenda || '';
        }
        if (committeeInput) {
            committeeInput.value = bar.dataset.committee || '';
        }
        userNameInput.value = bar.dataset.name || '';

        if (officeInput) {
            officeInput.value = bar.dataset.office || '';
        }

        if (roomSelect) {
            roomSelect.value = bar.dataset.room || defaultRoom;
        }

        // Anyone who can't edit this reservation — an admin looking at someone
        // else's slot, a logged-in user looking at someone else's slot, or a
        // logged-out visitor — gets a read-only view of the details instead
        // of the click doing nothing.
        const readOnly = !canManage;
        const detailsHidden = bar.dataset.detailsHidden === '1';
        descriptionInput.disabled = readOnly;
        if (agendaInput) {
            agendaInput.disabled = readOnly;
        }
        if (committeeInput) {
            committeeInput.disabled = readOnly;
        }
        userNameInput.disabled = readOnly;
        if (officeInput) {
            officeInput.disabled = readOnly;
        }
        if (roomSelect) {
            roomSelect.disabled = readOnly;
        }
        startTimeSelect.disabled = readOnly;
        endTimeSelect.disabled = readOnly;
        reserveButton.hidden = readOnly;

        if (isPrivateInput) {
            isPrivateInput.checked = bar.dataset.private === '1';
            isPrivateInput.disabled = readOnly;
        }
        if (privateNote) {
            privateNote.hidden = !detailsHidden;
        }

        // Every other field in a read-only view is locked to the reservation
        // owner only, but an admin still needs to be able to flip this one
        // switch on someone else's reservation — so it stays enabled for
        // admins even when the rest of the form is read-only.
        if (notifySmsInput) {
            const canToggleSms = canManage || window.IS_ADMIN === true;
            notifySmsInput.checked = bar.dataset.notifySms === '1';
            notifySmsInput.disabled = !canToggleSms;
        }

        inviteeNames = [];
        if (!detailsHidden) {
            try {
                const parsed = JSON.parse(bar.dataset.invitees || '[]');
                if (Array.isArray(parsed)) {
                    inviteeNames = parsed.map((item) => {
                        if (item && typeof item === 'object') {
                            return { name: item.name || '', mobile: item.mobile || '' };
                        }
                        return { name: String(item || ''), mobile: '' };
                    });
                }
            } catch (e) {
                inviteeNames = [];
            }
        }
        setInviteesReadOnly(readOnly);

        modalTitle.textContent = readOnly ? 'مشاهده رزرو' : 'ویرایش رزرو';
        reserveButton.textContent = 'ذخیره تغییرات';

        if (repeatOption) {
            repeatOption.hidden = true;
        }
        if (repeatEnabledInput) {
            repeatEnabledInput.checked = false;
        }
        if (repeatCountRow) {
            repeatCountRow.hidden = true;
        }

        if (cancelForm && reservationIdInput) {
            cancelForm.hidden = !canCancel;
            reservationIdInput.value = bar.dataset.reservationId || '';
        }

        // The date-only shortcut is only for the person who booked this
        // reservation — same audience as the full edit form.
        if (changeDateBtn) {
            changeDateBtn.hidden = !canManage;
        }
        showReservationForm();

        modal.hidden = false;
        if (!readOnly) {
            descriptionInput.focus();
        }
    }

    if (changeDateBtn) {
        changeDateBtn.addEventListener('click', showChangeDateForm);
    }

    if (changeDateBackBtn) {
        changeDateBackBtn.addEventListener('click', () => {
            showReservationForm();
            if (cancelForm && reservationIdInput) {
                cancelForm.hidden = editReservationIdInput.value === '';
            }
        });
    }

    if (changeStartTimeSelect && changeEndTimeSelect) {
        changeStartTimeSelect.addEventListener('change', () => {
            const startMinutes = timeToMinutes(changeStartTimeSelect.value);
            const endMinutes = timeToMinutes(changeEndTimeSelect.value);
            if (endMinutes <= startMinutes) {
                changeEndTimeSelect.value = minutesToTime(clampMinutes(startMinutes + SLOT_STEP_MINUTES));
            }
        });
    }

    if (changeDateForm) {
        changeDateForm.addEventListener('submit', (event) => {
            if (!newReservationDateInput.value) {
                event.preventDefault();
                showToast('لطفا تاریخ جدید را انتخاب کنید.', 'error');
                return;
            }
            if (changeStartTimeSelect && changeEndTimeSelect
                && timeToMinutes(changeEndTimeSelect.value) <= timeToMinutes(changeStartTimeSelect.value)) {
                event.preventDefault();
                showToast('ساعت پایان باید بعد از ساعت شروع باشد.', 'error');
            }
        });
    }

    function closeModal() {
        modal.hidden = true;
        startTimeSelect.disabled = false;
        endTimeSelect.disabled = false;
        showReservationForm();
    }

    document.querySelectorAll('.timeline').forEach((timeline) => {
        timeline.addEventListener('click', (event) => {
            const bar = event.target.closest('.reservation-bar');

            if (bar) {
                openBarModal(bar, timeline);
                return;
            }

            if (timeline.dataset.locked === '1') {
                showToast('برای رزرو ابتدا باید وارد سیستم شوید.', 'error');
                return;
            }

            const todayDate = window.SERVER_TODAY_DATE;
            if (timeline.dataset.past === '1' || (todayDate && timeline.dataset.date < todayDate)) {
                showToast('این تاریخ گذشته است و امکان رزرو برای روزهای گذشته وجود ندارد.', 'error');
                return;
            }

            const rect = timeline.getBoundingClientRect();
            const ratio = Math.min(1, Math.max(0, (rect.right - event.clientX) / rect.width));
            const clickedMinutes = DAY_START_MINUTES + ratio * (DAY_END_MINUTES - DAY_START_MINUTES);
            openCreateModal(timeline, clickedMinutes);
        });
    });

    if (startTimeSelect && endTimeSelect) {
        startTimeSelect.addEventListener('change', () => {
            const startMinutes = timeToMinutes(startTimeSelect.value);
            const endMinutes = timeToMinutes(endTimeSelect.value);
            if (endMinutes <= startMinutes) {
                endTimeSelect.value = minutesToTime(clampMinutes(startMinutes + SLOT_STEP_MINUTES));
            }
        });
    }

    function timeToMinutes(value) {
        const [h, m] = value.split(':').map(Number);
        return (h * 60) + m;
    }

    document.querySelectorAll('[data-close-modal]').forEach((button) => {
        button.addEventListener('click', closeModal);
    });

    // Intentionally no outside-click or Escape handler here: the reservation
    // form should only close via the cancel button (data-close-modal above)
    // or a page refresh, so an accidental click outside the form doesn't
    // discard what the user has typed.

    if (cancelForm) {
        cancelForm.addEventListener('submit', (event) => {
            if (cancelForm.dataset.confirmed === '1') {
                cancelForm.dataset.confirmed = '';
                return;
            }
            event.preventDefault();
            showConfirm('آیا از حذف این رزرو مطمئن هستید؟').then((confirmed) => {
                if (confirmed) {
                    cancelForm.dataset.confirmed = '1';
                    cancelForm.requestSubmit ? cancelForm.requestSubmit() : cancelForm.submit();
                }
            });
        });
    }

    document.querySelectorAll('.reject-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === '1') {
                form.dataset.confirmed = '';
                return;
            }
            event.preventDefault();
            showConfirm('آیا از رد این درخواست رزرو مطمئن هستید؟').then((confirmed) => {
                if (confirmed) {
                    form.dataset.confirmed = '1';
                    form.requestSubmit ? form.requestSubmit() : form.submit();
                }
            });
        });
    });

    const usersFab = document.getElementById('users_fab');
    const usersModal = document.getElementById('users_modal');

    if (usersFab && usersModal) {
        usersFab.addEventListener('click', () => {
            usersModal.hidden = false;
        });

        usersModal.querySelectorAll('[data-close-users-modal]').forEach((button) => {
            button.addEventListener('click', () => {
                usersModal.hidden = true;
            });
        });

        usersModal.addEventListener('click', (event) => {
            if (event.target === usersModal) {
                usersModal.hidden = true;
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !usersModal.hidden) {
                usersModal.hidden = true;
            }
        });
    }

    document.querySelectorAll('.reject-signup-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === '1') {
                form.dataset.confirmed = '';
                return;
            }
            event.preventDefault();
            showConfirm('آیا از رد این درخواست ثبت‌نام مطمئن هستید؟').then((confirmed) => {
                if (confirmed) {
                    form.dataset.confirmed = '1';
                    form.requestSubmit ? form.requestSubmit() : form.submit();
                }
            });
        });
    });

    document.querySelectorAll('.promote-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === '1') {
                form.dataset.confirmed = '';
                return;
            }
            event.preventDefault();
            showConfirm('این کاربر به ادمین تبدیل شود و به همه امکانات ادمین دسترسی پیدا کند؟').then((confirmed) => {
                if (confirmed) {
                    form.dataset.confirmed = '1';
                    form.requestSubmit ? form.requestSubmit() : form.submit();
                }
            });
        });
    });

    document.querySelectorAll('.demote-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === '1') {
                form.dataset.confirmed = '';
                return;
            }
            event.preventDefault();
            showConfirm('دسترسی ادمین این کاربر لغو شود؟').then((confirmed) => {
                if (confirmed) {
                    form.dataset.confirmed = '1';
                    form.requestSubmit ? form.requestSubmit() : form.submit();
                }
            });
        });
    });

    document.querySelectorAll('.user-delete-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === '1') {
                form.dataset.confirmed = '';
                return;
            }
            event.preventDefault();
            showConfirm('آیا از حذف این کاربر مطمئن هستید؟ این عملیات غیرقابل بازگشت است.').then((confirmed) => {
                if (confirmed) {
                    form.dataset.confirmed = '1';
                    form.requestSubmit ? form.requestSubmit() : form.submit();
                }
            });
        });
    });

    document.querySelectorAll('#reservation_form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (timeToMinutes(endTimeSelect.value) <= timeToMinutes(startTimeSelect.value)) {
                event.preventDefault();
                showToast('ساعت پایان باید بعد از ساعت شروع باشد.', 'error');
            }
        });
    });
}());
