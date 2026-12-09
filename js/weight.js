// Changes the price on a vegetable or fruit card when you choose 250 g, 500 g or 1 kg.
// Each weight button has its price in data-price (worked out in weight-picker.php).
document.addEventListener('change', function (event) {
    var input = event.target;

    if (input.name !== 'grams' || !input.closest('.weight-form')) {
        return;
    }

    var price = Number(input.dataset.price);
    input.closest('.weight-form').querySelector('.weight-price').textContent = 'NPR ' + price.toLocaleString('en-US');
});
