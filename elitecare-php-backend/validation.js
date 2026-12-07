document.addEventListener('DOMContentLoaded', () => {
    const appointmentForm = document.getElementById('appointmentForm');
    const billingForm = document.getElementById('billingForm');
    let csrfToken = '';

    async function getCsrfToken() {
        const response = await fetch('api.php?resource=auth&action=me', {
            method: 'GET',
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        const result = await response.json();
        if (!response.ok || !result.data || !result.data.user) {
            throw new Error((result && result.error) || 'Please sign in to continue.');
        }
        csrfToken = result.data.csrfToken;
        return csrfToken;
    }

    async function apiRequest(resource, method, data) {
        const options = {
            method,
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        };
        if (method === 'POST') {
            if (!csrfToken) await getCsrfToken();
            options.headers['Content-Type'] = 'application/json';
            options.headers['X-CSRF-Token'] = csrfToken;
            options.body = JSON.stringify(data || {});
        }

        const response = await fetch(`api.php?resource=${encodeURIComponent(resource)}`, options);
        let result;
        try {
            result = await response.json();
        } catch {
            throw new Error('The server did not return a valid response.');
        }
        if (!response.ok) {
            if (response.status === 403) csrfToken = '';
            throw new Error(result.error || 'The request could not be completed.');
        }
        return result.data;
    }

    function showMessage(element, message) {
        element.textContent = message;
        element.style.display = 'block';
    }

    function hideMessage(element) {
        element.textContent = '';
        element.style.display = 'none';
    }

    function setFieldError(input, error, invalid) {
        input.classList.toggle('input-error', invalid);
        error.style.display = invalid ? 'block' : 'none';
        input.setAttribute('aria-invalid', String(invalid));
    }

    function addCell(row, value) {
        const cell = document.createElement('td');
        cell.textContent = value == null ? '' : String(value);
        row.appendChild(cell);
    }

    function addBadgeCell(row, status) {
        const cell = document.createElement('td');
        const badge = document.createElement('span');
        badge.className = `badge ${status === 'Paid' || status === 'Confirmed' ? 'badge-confirmed' : 'badge-pending'}`;
        badge.textContent = status;
        cell.appendChild(badge);
        row.appendChild(cell);
    }

    async function loadAppointments() {
        const tableBody = document.getElementById('appointmentTableBody');
        const rows = await apiRequest('appointments', 'GET');
        tableBody.replaceChildren();
        rows.forEach((appointment) => {
            const row = document.createElement('tr');
            addCell(row, appointment.patientName);
            addCell(row, appointment.doctor);
            addCell(row, appointment.appointmentDate);
            addCell(row, appointment.appointmentTime);
            addCell(row, appointment.reason);
            addBadgeCell(row, appointment.status);
            tableBody.appendChild(row);
        });
    }

    async function loadBills() {
        const tableBody = document.getElementById('billingTableBody');
        const rows = await apiRequest('billing', 'GET');
        tableBody.replaceChildren();
        rows.forEach((bill) => {
            const row = document.createElement('tr');
            addCell(row, bill.patientName);
            addCell(row, Number(bill.totalAmount).toFixed(2));
            addCell(row, bill.paymentMethod);
            addBadgeCell(row, bill.paymentStatus);
            tableBody.appendChild(row);
        });
    }

    if (appointmentForm) {
        const errorBanner = document.getElementById('appointmentError');
        const successBanner = document.getElementById('apptsuccess');
        const appointmentDate = document.getElementById('appointmentDate');
        const today = new Date();
        appointmentDate.min = [
            today.getFullYear(),
            String(today.getMonth() + 1).padStart(2, '0'),
            String(today.getDate()).padStart(2, '0'),
        ].join('-');

        loadAppointments().catch((error) => showMessage(errorBanner, error.message));

        appointmentForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            hideMessage(errorBanner);
            hideMessage(successBanner);

            const fields = {
                patientName: document.getElementById('patientName'),
                patientEmail: document.getElementById('patientEmail'),
                patientPhone: document.getElementById('patientPhone'),
                doctor: document.getElementById('doctor'),
                appointmentDate,
                appointmentTime: document.getElementById('appointmentTime'),
                reason: document.getElementById('reason'),
            };
            const errors = {
                patientName: document.getElementById('patientNameError'),
                patientEmail: document.getElementById('patientEmailError'),
                patientPhone: document.getElementById('patientPhoneError'),
                doctor: document.getElementById('doctorError'),
                appointmentDate: document.getElementById('appointmentDateError'),
                appointmentTime: document.getElementById('appointmentTimeError'),
                reason: document.getElementById('reasonError'),
            };
            const time = fields.appointmentTime.value;
            const timeIsInRange = /^(?:(?:09|1[0-6]):[0-5][0-9]|17:00)$/.test(time);
            const invalid = {
                patientName: fields.patientName.value.trim().length < 3,
                patientEmail: !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(fields.patientEmail.value.trim()),
                patientPhone: !/^\+?[0-9\s()-]{7,32}$/.test(fields.patientPhone.value.trim()),
                doctor: !fields.doctor.value,
                appointmentDate: !fields.appointmentDate.value || fields.appointmentDate.value < appointmentDate.min,
                appointmentTime: !timeIsInRange,
                reason: fields.reason.value.trim().length > 1000,
            };

            Object.keys(invalid).forEach((key) => setFieldError(fields[key], errors[key], invalid[key]));
            if (Object.values(invalid).some(Boolean)) return;

            const submitButton = appointmentForm.querySelector('button[type="submit"]');
            submitButton.disabled = true;
            try {
                await apiRequest('appointments', 'POST', {
                    patientName: fields.patientName.value.trim(),
                    patientEmail: fields.patientEmail.value.trim(),
                    patientPhone: fields.patientPhone.value.trim(),
                    doctor: fields.doctor.value,
                    appointmentDate: fields.appointmentDate.value,
                    appointmentTime: fields.appointmentTime.value,
                    reason: fields.reason.value.trim(),
                });
                appointmentForm.reset();
                await loadAppointments();
                showMessage(successBanner, 'Appointment booked successfully!');
            } catch (error) {
                showMessage(errorBanner, error.message);
            } finally {
                submitButton.disabled = false;
            }
        });
    }

    if (billingForm) {
        const errorBanner = document.getElementById('billingError');
        const successBanner = document.getElementById('billSuccess');
        loadBills().catch((error) => showMessage(errorBanner, error.message));

        billingForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            hideMessage(errorBanner);
            hideMessage(successBanner);

            const fields = {
                name: document.getElementById('billPatientName'),
                consultationFee: document.getElementById('consultfee'),
                medicalFee: document.getElementById('medicalfee'),
                paymentMethod: document.getElementById('paymentmethod'),
                paymentStatus: document.getElementById('paymentstatus'),
            };
            const errors = {
                name: document.getElementById('billPatientNameError'),
                consultationFee: document.getElementById('consultfeeError'),
                medicalFee: document.getElementById('medicalfeeError'),
                paymentMethod: document.getElementById('paymentmethodError'),
                paymentStatus: document.getElementById('paymentstatusError'),
            };
            const invalid = {
                name: fields.name.value.trim().length < 3,
                consultationFee: fields.consultationFee.value === '' || !Number.isFinite(Number(fields.consultationFee.value)) || Number(fields.consultationFee.value) < 0,
                medicalFee: fields.medicalFee.value === '' || !Number.isFinite(Number(fields.medicalFee.value)) || Number(fields.medicalFee.value) < 0,
                paymentMethod: !fields.paymentMethod.value,
                paymentStatus: !fields.paymentStatus.value,
            };

            Object.keys(invalid).forEach((key) => setFieldError(fields[key], errors[key], invalid[key]));
            if (Object.values(invalid).some(Boolean)) return;

            const submitButton = billingForm.querySelector('button[type="submit"]');
            submitButton.disabled = true;
            try {
                await apiRequest('billing', 'POST', {
                    patientName: fields.name.value.trim(),
                    consultationFee: Number(fields.consultationFee.value),
                    medicalFee: Number(fields.medicalFee.value),
                    paymentMethod: fields.paymentMethod.value,
                    paymentStatus: fields.paymentStatus.value,
                });
                billingForm.reset();
                await loadBills();
                showMessage(successBanner, 'Invoice generated and recorded successfully!');
            } catch (error) {
                showMessage(errorBanner, error.message);
            } finally {
                submitButton.disabled = false;
            }
        });
    }
});
