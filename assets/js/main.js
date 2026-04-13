// Auto-calculate split preview on Add Transaction form
document.addEventListener('DOMContentLoaded', function () {
    const totalInput    = document.getElementById('total_amount');
    const expenseInput  = document.getElementById('expense_amount');
    const typeSelect    = document.getElementById('type');
    const previewBox    = document.getElementById('split-preview');

    function updatePreview() {
        if (!totalInput || !previewBox) return;

        const total   = parseFloat(totalInput.value) || 0;
        const expense = parseFloat(expenseInput ? expenseInput.value : 0) || 0;
        const type    = typeSelect ? typeSelect.value : 'internal';

        let net = total - expense;
        if (net < 0) net = 0;

        let swbShare, vihangShare, ratio;

        if (type === 'outsourced') {
            swbShare    = net * 0.50;
            vihangShare = net * 0.50;
            ratio       = '50% / 50%';
        } else {
            swbShare    = net * 0.60;
            vihangShare = net * 0.40;
            ratio       = '60% / 40%';
        }

        previewBox.innerHTML = `
            <div class="row text-center">
                <div class="col-4">
                    <div class="small text-muted">Net Amount</div>
                    <div class="fw-bold fs-5">₹${net.toLocaleString('en-IN', {minimumFractionDigits: 2})}</div>
                </div>
                <div class="col-4">
                    <div class="small text-muted">SWB (${ratio.split('/')[0].trim()})</div>
                    <div class="fw-bold fs-5 text-primary">₹${swbShare.toLocaleString('en-IN', {minimumFractionDigits: 2})}</div>
                </div>
                <div class="col-4">
                    <div class="small text-muted">Vihang (${ratio.split('/')[1].trim()})</div>
                    <div class="fw-bold fs-5 text-success">₹${vihangShare.toLocaleString('en-IN', {minimumFractionDigits: 2})}</div>
                </div>
            </div>
            <div class="text-center mt-2 small text-muted">Split Ratio: <strong>${ratio}</strong></div>
        `;
        previewBox.classList.remove('d-none');
    }

    if (totalInput)   totalInput.addEventListener('input', updatePreview);
    if (expenseInput) expenseInput.addEventListener('input', updatePreview);
    if (typeSelect)   typeSelect.addEventListener('change', updatePreview);
});
