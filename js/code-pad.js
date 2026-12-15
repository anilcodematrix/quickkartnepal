// Delivery code on rider/deliver.php: 4 boxes and a number pad, like a phone's PIN screen.
// The real input stays in the form (hidden); the pad and the keyboard both fill it.
// Without JavaScript the normal input box is used instead.
(function () {
    var form = document.querySelector('.code-form');
    var pad = form && form.querySelector('.keypad');
    if (!pad) {
        return;
    }

    var input = form.querySelector('input[name="code"]');
    var boxes = form.querySelectorAll('.code-boxes span');

    // The pad is on: the browser must not check the hidden input itself, this script does it
    form.classList.add('pad-on');
    pad.hidden = false;
    input.removeAttribute('required');
    input.removeAttribute('pattern');
    input.removeAttribute('autofocus');
    input.blur();

    function show() {
        boxes.forEach(function (box, n) {
            box.textContent = input.value[n] || '';
            box.classList.toggle('filled', n < input.value.length);
        });
    }

    function press(key) {
        if (key === 'back') {
            input.value = input.value.slice(0, -1);
        } else if (key === 'clear') {
            input.value = '';
        } else if (input.value.length < 4) {
            input.value += key;
        }
        form.classList.remove('wrong');
        show();
    }

    pad.addEventListener('click', function (event) {
        var button = event.target.closest('button');
        if (button) {
            press(button.dataset.key);
        }
    });

    // Typing on a keyboard works too
    document.addEventListener('keydown', function (event) {
        if (/^[0-9]$/.test(event.key)) {
            press(event.key);
        } else if (event.key === 'Backspace') {
            press('back');
        } else {
            return;
        }
        event.preventDefault();
    });

    // Only send when all 4 numbers are there
    form.addEventListener('submit', function (event) {
        if (!/^[0-9]{4}$/.test(input.value)) {
            event.preventDefault();
            form.classList.add('wrong');
        }
    });

    show();
})();
