// Chat page (account/chat.php):
// - every 4 seconds, ask for messages newer than the last one and add them to the list
// - send a message without loading the page again (if this fails, the form is sent the normal way)
// - a quick reply button puts its text in the box and sends it
(function () {
    var list = document.querySelector('.chat-list');
    if (!list) {
        return;
    }
    var form = document.querySelector('.chat-form');
    var last = parseInt(list.dataset.last, 10) || 0;

    function scrollDown() {
        list.scrollTop = list.scrollHeight;
    }

    function addMessage(message) {
        var empty = list.querySelector('.chat-empty');
        if (empty) {
            empty.remove();
        }
        var bubble = document.createElement('div');
        bubble.className = 'bubble' + (message.mine ? ' mine' : '') + (message.old ? ' old' : '');
        if (message.old) {
            var who = document.createElement('span');
            who.className = 'bubble-who';
            who.textContent = 'Earlier rider';
            bubble.appendChild(who);
        }
        bubble.appendChild(document.createTextNode(message.body));   // a text node: a message can never add HTML to the page
        var time = document.createElement('small');
        time.textContent = message.time;
        bubble.appendChild(time);
        list.appendChild(bubble);
    }

    function loadNew() {
        return fetch(list.dataset.url + '&after=' + last, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (response) {
                return response.json();
            })
            .then(function (data) {
                data.messages.forEach(function (message) {
                    addMessage(message);
                    last = message.id;
                });
                if (data.messages.length) {
                    scrollDown();
                }
                // The order was delivered while the chat was open
                if (!data.open && form) {
                    location.reload();
                }
            })
            .catch(function () {
                // No internet for a moment: try again next time
            });
    }

    scrollDown();
    setInterval(loadNew, 4000);

    if (!form) {
        return;
    }
    var box = form.querySelector('input[name="body"]');

    form.addEventListener('submit', function (event) {
        if (box.value.trim() === '') {
            return;
        }
        event.preventDefault();
        var data = new FormData(form);
        var text = box.value;
        box.value = '';
        fetch(form.action + '&json=1', { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) {
                return response.json();
            })
            .then(function (result) {
                if (!result.ok) {
                    alert(result.error);
                }
                loadNew();
            })
            .catch(function () {
                box.value = text;
                form.submit();   // could not send in the background: send the normal way
            });
    });

    document.querySelectorAll('.quick-reply').forEach(function (button) {
        button.addEventListener('click', function () {
            box.value = button.textContent;
            form.requestSubmit();
        });
    });
})();
