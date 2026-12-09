<?php
// The three account type cards: Customer, Shop owner, Rider.
// Used on the sign up page and the Google "Finish signing up" page.
// Needs $role: the type to show as chosen, or '' to choose none.
?>
<span class="label">I want to join as</span>
<div class="roles">
    <label class="role">
        <input type="radio" name="role" value="customer" <?= $role === 'customer' ? 'checked' : '' ?> required>
        <span class="role-box">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2l2.4 10.5a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 8H6"/><circle cx="9" cy="19.5" r="1.5"/><circle cx="17" cy="19.5" r="1.5"/></svg>
            Customer
        </span>
    </label>
    <label class="role">
        <input type="radio" name="role" value="vendor" <?= $role === 'vendor' ? 'checked' : '' ?>>
        <span class="role-box">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10v10h16V10"/><path d="M3 10l2-6h14l2 6"/><path d="M3 10a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/><path d="M10 20v-5h4v5"/></svg>
            Shop owner
        </span>
    </label>
    <label class="role">
        <input type="radio" name="role" value="rider" <?= $role === 'rider' ? 'checked' : '' ?>>
        <span class="role-box">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="5.5" cy="17" r="3.5"/><circle cx="18.5" cy="17" r="3.5"/><path d="M5.5 17L9 10h6l3.5 7"/><path d="M9 10l3 7"/><path d="M15 10l-1.5-4H16"/></svg>
            Rider
        </span>
    </label>
</div>
