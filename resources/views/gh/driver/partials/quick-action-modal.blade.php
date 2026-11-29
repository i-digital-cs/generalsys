{{-- GH-11 — Driver quick pickup/delivery confirm modal (mobile-first). --}}
<div
    class="modal fade"
    id="gh-driver-quick-modal"
    tabindex="-1"
    aria-labelledby="gh-driver-quick-modal-title"
    aria-hidden="true"
    data-gh-quick-modal
>
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content gh-quick-modal">
            <div class="modal-header">
                <h2 class="modal-title h5" id="gh-driver-quick-modal-title" data-gh-quick-title>
                    {{ __('gh.driver.quick_title') }}
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('gh.driver.quick_cancel') }}"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger d-none py-2 small" role="alert" data-gh-quick-error></div>
                <div class="alert alert-warning d-none py-2 small" role="status" data-gh-quick-unavailable></div>

                <dl class="gh-quick-modal__meta mb-3">
                    <div>
                        <dt class="form-label mb-0">{{ __('gh.driver.quick_reference') }}</dt>
                        <dd class="hp-value num-ltr mb-2" data-gh-quick-reference>—</dd>
                    </div>
                    <div>
                        <dt class="form-label mb-0">{{ __('gh.driver.quick_customer') }}</dt>
                        <dd class="hp-value mb-2" data-gh-quick-customer>—</dd>
                    </div>
                    <div>
                        <dt class="form-label mb-0">{{ __('gh.driver.quick_confirm_time') }}</dt>
                        <dd class="hp-value num-ltr mb-0" data-gh-quick-time>—</dd>
                    </div>
                </dl>

                <form id="gh-driver-quick-form" data-gh-quick-form novalidate>
                    @csrf
                    <input type="hidden" name="expected_remaining_due" value="" data-gh-quick-expected-remaining>
                    <div class="d-none" data-gh-quick-payment>
                        <div class="mb-2">
                            <div class="form-label mb-1">{{ __('gh.driver.remaining_due_label') }}</div>
                            <p class="hp-value num-ltr fs-5 mb-1" data-gh-quick-remaining>—</p>
                            <p class="small text-body-secondary mb-0 d-none" data-gh-quick-pending-hint></p>
                            <div class="text-danger small mt-1 d-none" data-gh-quick-field-error="expected_remaining_due"></div>
                        </div>

                        <fieldset class="mb-3" data-gh-quick-method-wrap>
                            <legend class="form-label">{{ __('gh.driver.payment_method') }}</legend>
                            <div class="d-grid gap-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="payment_method" id="gh-quick-pay-cash" value="CASH">
                                    <label class="form-check-label" for="gh-quick-pay-cash">{{ __('gh.driver.method_CASH') }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="payment_method" id="gh-quick-pay-online" value="ONLINE">
                                    <label class="form-check-label" for="gh-quick-pay-online">{{ __('gh.driver.method_ONLINE') }}</label>
                                </div>
                            </div>
                            <div class="text-danger small mt-1 d-none" data-gh-quick-field-error="payment_method"></div>
                        </fieldset>

                        <div class="mb-3 d-none" data-gh-quick-cash-wrap>
                            <label class="form-label" for="gh-quick-cash-amount">{{ __('gh.driver.cash_collected_prompt') }}</label>
                            <input
                                id="gh-quick-cash-amount"
                                type="number"
                                inputmode="decimal"
                                step="0.01"
                                min="0.01"
                                name="cash_collected_amount"
                                class="form-control form-control-lg"
                                autocomplete="off"
                            >
                            <div class="form-text">{{ __('gh.driver.cash_collected_hint') }}</div>
                            <div class="text-danger small mt-1 d-none" data-gh-quick-field-error="cash_collected_amount"></div>
                        </div>
                    </div>

                    <div class="alert alert-success py-2 small d-none mb-3" role="status" data-gh-quick-already-paid>
                        {{ __('gh.driver.already_paid') }}
                    </div>

                    <div class="mb-0">
                        <label class="form-label" for="gh-quick-notes">{{ __('gh.driver.quick_notes') }}</label>
                        <textarea id="gh-quick-notes" name="notes" rows="2" class="form-control" maxlength="5000"></textarea>
                        <div class="text-danger small mt-1 d-none" data-gh-quick-field-error="notes"></div>
                    </div>
                </form>
            </div>
            <div class="modal-footer flex-wrap gap-2">
                <a href="#" class="btn btn-outline-secondary btn-sm" data-gh-quick-detail>
                    {{ __('gh.board.view') }}
                </a>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    {{ __('gh.driver.quick_cancel') }}
                </button>
                <button type="submit" form="gh-driver-quick-form" class="btn btn-primary" data-gh-quick-submit>
                    <span data-gh-quick-submit-label>{{ __('gh.driver.quick_confirm') }}</span>
                    <span class="d-none" data-gh-quick-submit-loading>{{ __('gh.driver.quick_saving') }}</span>
                </button>
            </div>
        </div>
    </div>
</div>
