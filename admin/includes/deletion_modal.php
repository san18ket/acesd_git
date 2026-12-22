<?php
if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}
$__delModalCsrf = function_exists('ensureCsrfToken') ? ensureCsrfToken() : '';
$__delAjaxUrl   = adminUrl('ajax/deletion.php');
?>
<!-- Reusable Dependency-Aware Deletion Modal -->
<style>
    .adm-del-backdrop {
        position: fixed; inset: 0; z-index: 1080;
        background: rgba(11, 31, 58, 0.58);
        backdrop-filter: blur(3px);
        display: none; align-items: center; justify-content: center;
        padding: 12px;
    }
    .adm-del-backdrop.is-open { display: flex; }
    .adm-del-dialog {
        background: #fff; border-radius: 18px; width: 100%; max-width: 760px;
        max-height: 92vh; display: flex; flex-direction: column;
        box-shadow: 0 24px 60px rgba(11, 31, 58, 0.28);
        overflow: hidden; border: 1px solid #e2e8f0;
    }
    .adm-del-head {
        background: #0B1F3A; color: #fff; padding: 14px 20px;
        display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-shrink: 0;
    }
    .adm-del-body { padding: 18px 20px; overflow-y: auto; flex: 1 1 auto; }
    .adm-del-foot {
        border-top: 1px solid #e2e8f0; background: #f8fafc; padding: 12px 20px;
        display: flex; align-items: center; justify-content: flex-end; gap: 10px; flex-wrap: wrap; flex-shrink: 0;
    }
    .adm-del-kpi-grid {
        display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin-bottom: 14px;
    }
    .adm-del-kpi {
        border: 1px solid #e2e8f0; border-radius: 12px; padding: 10px 12px; background: #f8fafc; text-align: center;
    }
    .adm-del-kpi .num { font-size: 1.25rem; font-weight: 800; line-height: 1.1; color: #0B1F3A; }
    .adm-del-kpi .lbl { font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #64748b; margin-top: 3px; }
    .adm-del-kpi.is-danger .num { color: #b91c1c; }
    .adm-del-kpi.is-amber .num { color: #b45309; }
    .adm-del-kpi.is-sky .num { color: #0369a1; }
    .adm-del-grp { border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; margin-bottom: 10px; }
    .adm-del-grp-head {
        width: 100%; border: 0; background: #f8fafc; padding: 10px 14px;
        display: flex; align-items: center; justify-content: space-between; gap: 8px;
        cursor: pointer; text-align: left; font-size: 0.82rem; font-weight: 700; color: #0B1F3A;
    }
    .adm-del-grp-head:hover { background: #f1f5f9; }
    .adm-del-grp-body { display: none; border-top: 1px solid #e2e8f0; max-height: 220px; overflow-y: auto; }
    .adm-del-grp.is-expanded .adm-del-grp-body { display: block; }
    .adm-del-badge {
        display: inline-flex; align-items: center; border-radius: 999px;
        padding: 2px 9px; font-size: 0.68rem; font-weight: 700; white-space: nowrap;
    }
    .adm-act-delete { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
    .adm-act-retain { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
    .adm-act-detach { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
    .adm-act-archive { background: #ecfeff; color: #0e7490; border: 1px solid #a5f3fc; }
    .adm-act-protected { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
    .adm-act-revoke, .adm-act-reverse_payment { background: #fdf2f8; color: #9d174d; border: 1px solid #fbcfe8; }
    @media (max-width: 640px) {
        .adm-del-backdrop { padding: 0; align-items: flex-end; }
        .adm-del-dialog { border-radius: 18px 18px 0 0; max-height: 94vh; height: auto; }
        .adm-del-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
</style>

<div id="acesdDelBackdrop" class="adm-del-backdrop" role="dialog" aria-modal="true" aria-labelledby="admDelTitle">
    <div class="adm-del-dialog">
        <div class="adm-del-head">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <i class="fas fa-shield-halved text-amber-300"></i>
                    <h3 id="admDelTitle" class="text-sm sm:text-base font-extrabold mb-0 truncate">Delete Record Review</h3>
                </div>
                <p id="admDelSubtitle" class="text-[11px] text-slate-300 mb-0 mt-0.5 truncate">Inspecting linked dependencies before confirmation</p>
            </div>
            <button type="button" id="admDelCloseBtn" class="border-0 bg-white/10 hover:bg-white/20 text-white rounded-lg w-8 h-8 flex items-center justify-center cursor-pointer shrink-0" aria-label="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div id="admDelBody" class="adm-del-body"></div>
        <div id="admDelFoot" class="adm-del-foot"></div>
    </div>
</div>

<script>
(function () {
    const DEL_ENDPOINT = <?= json_encode($__delAjaxUrl) ?>;
    const DEL_CSRF     = <?= json_encode($__delModalCsrf) ?>;

    const backdrop = document.getElementById('acesdDelBackdrop');
    const titleEl  = document.getElementById('admDelTitle');
    const subEl    = document.getElementById('admDelSubtitle');
    const bodyEl   = document.getElementById('admDelBody');
    const footEl   = document.getElementById('admDelFoot');

    let state = {
        entity: '', id: 0, mode: '', targetCategoryId: 0,
        preview: null, step: 1, onSuccess: null, didMutate: false,
    };

    const ACTION_LABELS = {
        delete: 'Permanently Delete',
        retain: 'Retain',
        detach: 'Detach',
        archive: 'Archive',
        revoke: 'Revoke',
        reverse_payment: 'Reverse Payment',
        protected: 'Protected',
    };

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
    }

    function closeModal() {
        backdrop.classList.remove('is-open');
        if (state.didMutate) {
            if (typeof state.onSuccess === 'function') {
                state.onSuccess();
            } else {
                window.location.reload();
            }
        }
    }

    document.getElementById('admDelCloseBtn').addEventListener('click', closeModal);
    backdrop.addEventListener('click', (e) => { if (e.target === backdrop) closeModal(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && backdrop.classList.contains('is-open')) closeModal(); });

    async function postDel(params) {
        const fd = new URLSearchParams(Object.assign({ csrf_token: DEL_CSRF }, params));
        const res = await fetch(DEL_ENDPOINT, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: fd.toString(),
        });
        let json = null;
        try { json = await res.json(); } catch {}
        return { ok: res.ok && json && json.success, status: res.status, data: json || { message: 'Unexpected server response.' } };
    }

    function renderLoading(msg) {
        bodyEl.innerHTML = `<div class="py-10 text-center text-slate-600 text-sm"><i class="fas fa-spinner fa-spin text-xl text-[#0B1F3A] mb-2 block"></i>${esc(msg || 'Analyzing database dependencies…')}</div>`;
        footEl.innerHTML = `<button type="button" class="btn btn-outline btn-sm" id="admDelCancelFoot">Cancel</button>`;
        footEl.querySelector('#admDelCancelFoot')?.addEventListener('click', closeModal);
    }

    function renderError(msg, canRetry) {
        bodyEl.innerHTML = `<div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"><i class="fas fa-triangle-exclamation mr-1.5"></i>${esc(msg)}</div>`;
        footEl.innerHTML = `${canRetry ? '<button type="button" class="btn btn-outline btn-sm" id="admDelRetryBtn"><i class="fas fa-rotate-right mr-1"></i>Refresh Preview</button>' : ''}<button type="button" class="btn btn-primary btn-sm" id="admDelCloseErr">Close</button>`;
        footEl.querySelector('#admDelCloseErr')?.addEventListener('click', closeModal);
        footEl.querySelector('#admDelRetryBtn')?.addEventListener('click', () => loadPreview());
    }

    async function loadPreview() {
        state.step = 1;
        renderLoading('Inspecting linked records and protections…');
        const r = await postDel({
            action: 'preview',
            entity: state.entity,
            record_id: String(state.id),
            mode: state.mode,
            target_category_id: String(state.targetCategoryId || 0),
        });
        if (!r.ok) {
            renderError(r.data.message || 'Unable to load deletion preview.', false);
            return;
        }
        state.preview = r.data;
        state.mode = r.data.mode || state.mode;
        renderStep1();
    }

    function renderGroupRows(items) {
        return `<table class="w-full text-xs border-collapse">
            <thead class="bg-slate-50 text-slate-600">
                <tr>
                    <th class="text-left px-3 py-2 font-bold">Record</th>
                    <th class="text-left px-3 py-2 font-bold">Identifier</th>
                    <th class="text-left px-3 py-2 font-bold">Status</th>
                    <th class="text-right px-3 py-2 font-bold">Planned Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                ${items.map((it) => `
                    <tr>
                        <td class="px-3 py-2">
                            <div class="font-semibold text-[#0B1F3A]">${esc(it.name)}</div>
                            ${it.meta ? `<div class="text-[11px] text-slate-500">${esc(it.meta)}</div>` : ''}
                            ${it.reason ? `<div class="text-[11px] text-amber-700 mt-0.5">${esc(it.reason)}</div>` : ''}
                        </td>
                        <td class="px-3 py-2 font-mono text-[11px] text-slate-700 whitespace-nowrap">${esc(it.identifier)}</td>
                        <td class="px-3 py-2 text-[11px] text-slate-600 whitespace-nowrap">${esc(it.status)}</td>
                        <td class="px-3 py-2 text-right whitespace-nowrap"><span class="adm-del-badge adm-act-${esc(it.action)}">${esc(ACTION_LABELS[it.action] || it.action)}</span></td>
                    </tr>
                `).join('')}
            </tbody>
        </table>`;
    }

    function renderStep1() {
        const p = state.preview;
        const c = p.counts || {};
        titleEl.textContent = (p.mode === 'archive' ? 'Archive ' : 'Delete ') + p.entity_label;
        subEl.textContent   = `${p.record_name} (${p.record_identifier})`;

        let html = `
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 mb-3 flex flex-wrap items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-sm font-extrabold text-[#0B1F3A] break-words">${esc(p.record_name)}</div>
                    <div class="text-xs text-slate-500 mt-0.5">${esc(p.entity_label)} &bull; <code class="font-mono font-bold text-[#0B1F3A]">${esc(p.record_identifier)}</code></div>
                </div>
                <span class="adm-del-badge ${p.has_protected ? 'adm-act-protected' : (p.has_dependencies ? 'adm-act-retain' : 'adm-act-detach')}">
                    ${p.has_dependencies ? `${c.total_linked} Linked Record(s)` : 'No Linked Records'}
                </span>
            </div>
        `;

        // Resolution options (Category / Course / Institute)
        if (Array.isArray(p.resolution_options) && p.resolution_options.length > 0) {
            html += `<div class="mb-3"><div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">Choose Action</div><div class="space-y-1.5">`;
            p.resolution_options.forEach((opt) => {
                const checked = opt.value === p.mode ? 'checked' : '';
                html += `<label class="flex items-start gap-2.5 rounded-xl border ${checked ? 'border-[#0B1F3A] bg-sky-50/40' : 'border-slate-200 bg-white'} p-2.5 cursor-pointer text-xs">
                    <input type="radio" name="admDelModeOpt" value="${esc(opt.value)}" ${checked} class="mt-0.5">
                    <div class="min-w-0 flex-1">
                        <div class="font-bold text-[#0B1F3A]">${esc(opt.label)}</div>
                        <div class="text-[11px] text-slate-600">${esc(opt.desc)}</div>
                        ${opt.value === 'move' && Array.isArray(opt.targets) && opt.targets.length > 0 ? `
                            <select id="admDelMoveCatSelect" class="mt-2 form-select form-select-sm text-xs max-w-xs" ${checked ? '' : 'disabled'}>
                                ${opt.targets.map((t) => `<option value="${t.id}" ${Number(state.targetCategoryId) === Number(t.id) ? 'selected' : ''}>${esc(t.name)}</option>`).join('')}
                            </select>
                        ` : ''}
                    </div>
                </label>`;
            });
            html += `</div></div>`;
        }

        // Summary KPI cards
        html += `<div class="adm-del-kpi-grid">
            <div class="adm-del-kpi is-danger"><div class="num">${c.delete || 0}</div><div class="lbl">To Delete</div></div>
            <div class="adm-del-kpi is-sky"><div class="num">${c.retain || 0}</div><div class="lbl">Retain</div></div>
            <div class="adm-del-kpi"><div class="num">${(c.detach || 0) + (c.archive || 0)}</div><div class="lbl">Detach / Archive</div></div>
            <div class="adm-del-kpi is-amber"><div class="num">${c.protected || 0}</div><div class="lbl">Protected</div></div>
        </div>`;

        // Warnings
        (p.warnings || []).forEach((w) => {
            html += `<div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900 mb-2.5"><i class="fas fa-triangle-exclamation mr-1.5"></i>${esc(w)}</div>`;
        });
        if (p.has_acetech) {
            html += `<div class="rounded-xl border border-sky-200 bg-sky-50 px-3.5 py-2 text-xs text-sky-900 mb-2.5"><i class="fas fa-link mr-1.5"></i>ACETECH integration source detected. The external ACETECH database is never modified.</div>`;
        }

        // Expandable dependency groups
        if (Array.isArray(p.groups) && p.groups.length > 0) {
            html += `<div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">Dependency Impact (${c.groups} Group${c.groups === 1 ? '' : 's'})</div>`;
            p.groups.forEach((g) => {
                html += `<div class="adm-del-grp" data-grp-key="${esc(g.key)}">
                    <button type="button" class="adm-del-grp-head js-grp-toggle">
                        <span class="inline-flex items-center gap-2 min-w-0">
                            <i class="fas fa-chevron-right text-[10px] text-slate-400 js-chev"></i>
                            <span class="truncate">${esc(g.label)}</span>
                            <span class="rounded-full bg-slate-200 text-slate-800 px-2 py-0.5 text-[10px] font-bold">${g.total}</span>
                        </span>
                        <span class="adm-del-badge adm-act-${esc(g.action)} shrink-0">${esc(ACTION_LABELS[g.action] || g.action)}</span>
                    </button>
                    <div class="adm-del-grp-body">
                        <div class="js-grp-table">${renderGroupRows(g.items)}</div>
                        ${g.truncated ? `<div class="p-2 text-center border-t border-slate-100"><button type="button" class="btn btn-outline btn-xs js-grp-more" data-key="${esc(g.key)}" data-offset="${g.items.length}" data-total="${g.total}">Load More (${g.total - g.items.length} remaining)</button></div>` : ''}
                    </div>
                </div>`;
            });
        } else {
            html += `<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-800"><i class="fas fa-circle-check mr-1.5"></i>No linked records found. This record can be removed cleanly.</div>`;
        }

        // Uploaded files preview
        if (Array.isArray(p.files) && p.files.length > 0 && p.mode !== 'archive') {
            html += `<div class="mt-3 text-[11px] text-slate-600"><i class="fas fa-paperclip mr-1"></i>Uploaded files checked post-commit: ${p.files.map((f) => `<code class="bg-slate-100 px-1.5 py-0.5 rounded">${esc(f.name)}${f.shared ? ' (shared, kept)' : ''}</code>`).join(' ')}</div>`;
        }

        bodyEl.innerHTML = html;

        // Wire resolution option radio changes
        bodyEl.querySelectorAll('input[name="admDelModeOpt"]').forEach((r) => {
            r.addEventListener('change', () => {
                state.mode = r.value;
                const sel = bodyEl.querySelector('#admDelMoveCatSelect');
                if (sel) state.targetCategoryId = Number(sel.value || 0);
                loadPreview();
            });
        });
        bodyEl.querySelector('#admDelMoveCatSelect')?.addEventListener('change', (e) => {
            state.targetCategoryId = Number(e.target.value || 0);
            loadPreview();
        });

        // Wire expandable groups
        bodyEl.querySelectorAll('.js-grp-toggle').forEach((btn) => {
            btn.addEventListener('click', () => {
                const grp = btn.closest('.adm-del-grp');
                const open = grp.classList.toggle('is-expanded');
                const chev = btn.querySelector('.js-chev');
                if (chev) chev.className = 'fas fa-chevron-' + (open ? 'down' : 'right') + ' text-[10px] text-slate-400 js-chev';
            });
        });

        // Lazy load more rows inside a large group
        bodyEl.querySelectorAll('.js-grp-more').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const key = btn.getAttribute('data-key');
                const off = Number(btn.getAttribute('data-offset') || 0);
                btn.disabled = true;
                btn.textContent = 'Loading…';
                const res = await postDel({
                    action: 'load_group', entity: state.entity, record_id: String(state.id),
                    mode: state.mode, target_category_id: String(state.targetCategoryId || 0),
                    group_key: key, offset: String(off), limit: '25',
                });
                if (res.ok && Array.isArray(res.data.items)) {
                    const tbl = btn.closest('.adm-del-grp-body').querySelector('.js-grp-table tbody');
                    res.data.items.forEach((it) => {
                        const tr = document.createElement('tr');
                        tr.innerHTML = `<td class="px-3 py-2"><div class="font-semibold text-[#0B1F3A]">${esc(it.name)}</div>${it.meta ? `<div class="text-[11px] text-slate-500">${esc(it.meta)}</div>` : ''}${it.reason ? `<div class="text-[11px] text-amber-700 mt-0.5">${esc(it.reason)}</div>` : ''}</td><td class="px-3 py-2 font-mono text-[11px] text-slate-700 whitespace-nowrap">${esc(it.identifier)}</td><td class="px-3 py-2 text-[11px] text-slate-600 whitespace-nowrap">${esc(it.status)}</td><td class="px-3 py-2 text-right whitespace-nowrap"><span class="adm-del-badge adm-act-${esc(it.action)}">${esc(ACTION_LABELS[it.action] || it.action)}</span></td>`;
                        tbl.appendChild(tr);
                    });
                    if (res.data.has_more) {
                        btn.disabled = false;
                        btn.setAttribute('data-offset', String(off + res.data.items.length));
                        btn.textContent = `Load More (${res.data.total - (off + res.data.items.length)} remaining)`;
                    } else {
                        btn.parentElement.remove();
                    }
                } else {
                    btn.disabled = false;
                    btn.textContent = 'Retry Load More';
                }
            });
        });

        // Footer buttons
        let footHtml = `<button type="button" class="btn btn-outline btn-sm" id="admDelCancel1">Cancel</button>`;
        if (p.can_execute) {
            const btnTxt = p.mode === 'archive' ? 'Confirm Archive' : (p.requires_advanced ? 'Continue to Confirmation' : 'Delete Record');
            const btnCls = p.mode === 'archive' ? 'btn-primary' : 'bg-rose-700 hover:bg-rose-800 text-white border-0';
            footHtml += `<button type="button" class="btn btn-sm ${btnCls}" id="admDelNextBtn">${esc(btnTxt)}</button>`;
        } else {
            footHtml += `<span class="text-xs font-semibold text-amber-800"><i class="fas fa-lock mr-1"></i>Permanent deletion blocked</span>`;
        }
        footEl.innerHTML = footHtml;
        footEl.querySelector('#admDelCancel1')?.addEventListener('click', closeModal);
        footEl.querySelector('#admDelNextBtn')?.addEventListener('click', () => {
            if (p.requires_advanced && p.mode !== 'archive') {
                renderStep2();
            } else {
                executePlan({ reason: '', typed_identifier: p.record_identifier, ack_checkbox: true, admin_password: '' });
            }
        });
    }

    function renderStep2() {
        const p = state.preview;
        state.step = 2;
        if (!p.is_highest_admin) {
            renderError('Only the highest authorized main administrator can execute dependency-aware cascade deletion.', false);
            return;
        }
        bodyEl.innerHTML = `
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-xs text-rose-900 mb-4 leading-relaxed">
                <strong>Warning:</strong> Deleting <strong>${esc(p.record_name)}</strong> (${esc(p.record_identifier)}) will permanently remove <strong>${p.counts.delete}</strong> eligible linked record(s) listed in the review (plus the main record). Records marked Retain, Protected, Archive, or Detach will be handled as shown. A private redacted recovery snapshot is written before execution.
            </div>
            <div id="admDelStep2Err" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs text-rose-800 mb-3"></div>
            <div class="space-y-3 text-xs">
                <div>
                    <label class="block font-bold text-[#0B1F3A] mb-1">Reason for Deletion <span class="text-rose-600">*</span></label>
                    <textarea id="admDelReason" rows="2" maxlength="500" class="form-control text-xs" placeholder="e.g. Duplicate test record approved for cleanup"></textarea>
                </div>
                <div>
                    <label class="block font-bold text-[#0B1F3A] mb-1">Type <code class="bg-slate-100 px-1.5 py-0.5 rounded font-mono text-rose-700">${esc(p.record_identifier)}</code> to confirm <span class="text-rose-600">*</span></label>
                    <input type="text" id="admDelTyped" class="form-control text-xs font-mono" autocomplete="off" placeholder="${esc(p.record_identifier)}" />
                </div>
                <div>
                    <label class="block font-bold text-[#0B1F3A] mb-1">Your Current Administrator Password <span class="text-rose-600">*</span></label>
                    <input type="password" id="admDelPwd" class="form-control text-xs" autocomplete="current-password" placeholder="Re-enter your password to authorize" />
                </div>
                <label class="flex items-start gap-2 rounded-xl border border-slate-200 bg-slate-50 p-2.5 cursor-pointer">
                    <input type="checkbox" id="admDelAck" class="mt-0.5" />
                    <span class="text-[11.5px] text-slate-700 font-semibold">I reviewed the dependency impact above and understand this permanent deletion cannot be undone through the normal interface.</span>
                </label>
            </div>
        `;
        footEl.innerHTML = `
            <button type="button" class="btn btn-outline btn-sm" id="admDelBackBtn"><i class="fas fa-arrow-left mr-1"></i>Back</button>
            <button type="button" class="btn btn-outline btn-sm" id="admDelCancel2">Cancel</button>
            <button type="button" class="btn btn-sm bg-rose-700 hover:bg-rose-800 text-white border-0" id="admDelConfirmBtn"><i class="fas fa-trash-alt mr-1"></i>Confirm Permanent Delete</button>
        `;
        footEl.querySelector('#admDelBackBtn').addEventListener('click', renderStep1);
        footEl.querySelector('#admDelCancel2').addEventListener('click', closeModal);
        footEl.querySelector('#admDelConfirmBtn').addEventListener('click', () => {
            const errBox = bodyEl.querySelector('#admDelStep2Err');
            const reason = (bodyEl.querySelector('#admDelReason')?.value || '').trim();
            const typed  = (bodyEl.querySelector('#admDelTyped')?.value || '').trim();
            const pwd    = bodyEl.querySelector('#admDelPwd')?.value || '';
            const ack    = Boolean(bodyEl.querySelector('#admDelAck')?.checked);

            const showErr = (m) => { errBox.textContent = m; errBox.classList.remove('hidden'); };
            if (reason.length < 5) return showErr('Please enter a deletion reason (at least 5 characters).');
            if (typed.toLowerCase() !== String(p.record_identifier).toLowerCase()) return showErr('Typed identifier does not match "' + p.record_identifier + '".');
            if (!pwd) return showErr('Please enter your current administrator password.');
            if (!ack) return showErr('Please check the confirmation checkbox to proceed.');

            errBox.classList.add('hidden');
            executePlan({ reason, typed_identifier: typed, ack_checkbox: true, admin_password: pwd });
        });
    }

    async function executePlan(conf) {
        const p = state.preview;
        renderLoading(p.mode === 'archive' ? 'Archiving record safely…' : 'Creating recovery snapshot and executing transactional deletion…');
        const r = await postDel({
            action: 'execute',
            entity: state.entity,
            record_id: String(state.id),
            plan_token: p.plan_token,
            reason: conf.reason || '',
            typed_identifier: conf.typed_identifier || '',
            ack_checkbox: conf.ack_checkbox ? '1' : '0',
            admin_password: conf.admin_password || '',
        });
        if (!r.ok) {
            renderError(r.data.message || 'Operation failed and database changes were rolled back.', Boolean(r.data.stale));
            return;
        }
        state.didMutate = true;
        renderResult(r.data);
    }

    function renderResult(res) {
        titleEl.textContent = (res.status === 'archived' ? 'Archive Complete' : 'Deletion Complete');
        subEl.textContent   = `${res.record_name} (${res.record_identifier})`;
        const b = res.breakdown || {};
        const renderMap = (label, obj) => {
            const entries = Object.entries(obj || {}).filter(([, v]) => Number(v) > 0);
            if (!entries.length) return '';
            return `<div class="mt-2"><div class="text-[11px] font-bold text-slate-600 mb-1">${esc(label)}</div><div class="flex flex-wrap gap-1.5">${entries.map(([k, v]) => `<span class="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-mono text-slate-800">${esc(k)}: <strong>${v}</strong></span>`).join('')}</div></div>`;
        };
        const pendingFiles = Array.isArray(res.pending_files) ? res.pending_files : [];
        bodyEl.innerHTML = `
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-xs text-emerald-900 mb-3">
                <i class="fas fa-circle-check mr-1.5"></i>Operation succeeded on ${esc(res.executed_at || '')}.
                ${res.backup_ref ? `<div class="mt-1 font-mono text-[11px]">Recovery Snapshot: <strong>${esc(res.backup_ref)}</strong></div>` : ''}
            </div>
            <div class="adm-del-kpi-grid">
                <div class="adm-del-kpi is-danger"><div class="num">${res.deleted_count || 0}</div><div class="lbl">Deleted</div></div>
                <div class="adm-del-kpi is-sky"><div class="num">${res.retained_count || 0}</div><div class="lbl">Retained</div></div>
                <div class="adm-del-kpi"><div class="num">${(res.detached_count || 0) + (res.archived_count || 0)}</div><div class="lbl">Detach / Archive</div></div>
                <div class="adm-del-kpi"><div class="num">${res.cleaned_files || 0}</div><div class="lbl">Files Cleaned</div></div>
            </div>
            ${renderMap('Deleted Breakdown', b.deleted)}
            ${renderMap('Detached / Moved Breakdown', b.detached)}
            ${renderMap('Archived Breakdown', b.archived)}
            ${res.skipped_shared > 0 ? `<div class="mt-2 text-[11px] text-slate-600"><i class="fas fa-circle-info mr-1"></i>${res.skipped_shared} shared uploaded file(s) were preserved.</div>` : ''}
            ${pendingFiles.length > 0 ? `<div class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                <strong>${pendingFiles.length} file(s) pending cleanup.</strong>
                <button type="button" class="btn btn-outline btn-xs ml-2" id="admRetryFilesBtn">Retry Cleanup</button>
            </div>` : ''}
        `;
        bodyEl.querySelector('#admRetryFilesBtn')?.addEventListener('click', async (ev) => {
            const btn = ev.currentTarget;
            btn.disabled = true;
            const r = await postDel({ action: 'retry_files' });
            btn.textContent = r.ok ? `Cleaned ${r.data.cleaned} file(s)` : 'Retry failed';
        });
        footEl.innerHTML = `<button type="button" class="btn btn-primary btn-sm" id="admDelDoneBtn">Return to List</button>`;
        footEl.querySelector('#admDelDoneBtn').addEventListener('click', closeModal);
    }

    window.AcesdDeleteModal = {
        open(opts) {
            state = {
                entity: opts.entity,
                id: Number(opts.id || 0),
                mode: opts.mode || '',
                targetCategoryId: Number(opts.targetCategoryId || 0),
                preview: null,
                step: 1,
                onSuccess: opts.onSuccess || null,
                didMutate: false,
            };
            titleEl.textContent = 'Delete Record Review';
            subEl.textContent   = opts.label ? String(opts.label) : 'Loading impact preview…';
            backdrop.classList.add('is-open');
            loadPreview();
        },
    };

    // Global delegated handler for any [data-acesd-delete] button across desktop, mobile & AJAX rows
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-acesd-delete]');
        if (!btn) return;
        e.preventDefault();
        if (typeof window.closeAllActionMenus === 'function') {
            window.closeAllActionMenus();
        }
        window.AcesdDeleteModal.open({
            entity: btn.getAttribute('data-entity') || '',
            id: Number(btn.getAttribute('data-id') || 0),
            label: btn.getAttribute('data-label') || '',
            mode: btn.getAttribute('data-mode') || '',
        });
    });
})();
</script>
