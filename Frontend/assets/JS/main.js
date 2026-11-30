document.addEventListener("DOMContentLoaded", () => {
    const shopButton = document.getElementById("shopButton");

    shopButton.addEventListener("click", () => {
        window.location.href = "pages/products.html";
    });
});