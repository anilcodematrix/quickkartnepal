// Adds an eye button to every password box, so you can show or hide what you typed.

var eyeIcon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
var eyeOffIcon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.6 5.1A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-2.4 3.3"/><path d="M6.6 6.6C3.7 8.4 2 12 2 12s3.5 7 10 7a9.7 9.7 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/><path d="M3 3l18 18"/></svg>';

document.querySelectorAll('input[type="password"]').forEach(function (input) {
    // Put the box inside a wrapper so the button can sit on its right side
    var wrap = document.createElement('div');
    wrap.className = 'password-wrap';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);

    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'password-toggle';
    button.title = 'Show password';
    button.setAttribute('aria-label', 'Show password');
    button.innerHTML = eyeIcon;
    wrap.appendChild(button);

    button.addEventListener('click', function () {
        var show = input.type === 'password';

        input.type = show ? 'text' : 'password';
        button.innerHTML = show ? eyeOffIcon : eyeIcon;
        button.title = show ? 'Hide password' : 'Show password';
        button.setAttribute('aria-label', button.title);
        input.focus();
    });
});
