(function () {
    "use strict";

    var searchForm = document.getElementById("siteSearch");
    var searchInput = document.getElementById("searchInput");
    var feedback = document.getElementById("searchFeedback");
    var searchableItems = Array.prototype.slice.call(document.querySelectorAll(".searchable-item"));
    var feedbackTimer;

    function showFeedback(message) {
        if (!feedback) {
            return;
        }

        feedback.textContent = message;
        feedback.classList.add("is-visible");
        window.clearTimeout(feedbackTimer);
        feedbackTimer = window.setTimeout(function () {
            feedback.classList.remove("is-visible");
        }, 3200);
    }

    function filterItems() {
        if (!searchInput) {
            return;
        }

        var query = searchInput.value.trim().toLocaleLowerCase("vi");
        var visibleCount = 0;

        searchableItems.forEach(function (item) {
            var matches = !query || item.textContent.toLocaleLowerCase("vi").indexOf(query) !== -1;
            item.classList.toggle("is-hidden", !matches);
            if (matches) {
                visibleCount += 1;
            }
        });

        if (query) {
            showFeedback(visibleCount ? "Tìm thấy " + visibleCount + " kết quả phù hợp." : "Không tìm thấy môn học hoặc thông báo phù hợp.");
        }
    }

    if (searchForm && searchInput) {
        searchForm.addEventListener("submit", function (event) {
            event.preventDefault();
            filterItems();
            if (searchInput.value.trim()) {
                var firstMatch = document.querySelector(".searchable-item:not(.is-hidden)");
                if (firstMatch) {
                    firstMatch.scrollIntoView({ behavior: "smooth", block: "center" });
                }
            }
        });

        searchInput.addEventListener("input", function () {
            if (!searchInput.value.trim()) {
                searchableItems.forEach(function (item) {
                    item.classList.remove("is-hidden");
                });
                if (feedback) {
                    feedback.classList.remove("is-visible");
                }
                return;
            }
            filterItems();
        });
    }

    document.querySelectorAll("#mainNavigation .nav-link").forEach(function (link) {
        link.addEventListener("click", function () {
            var navigation = document.getElementById("mainNavigation");
            if (navigation && navigation.classList.contains("show") && window.bootstrap) {
                window.bootstrap.Collapse.getOrCreateInstance(navigation).hide();
            }
        });
    });

    document.querySelectorAll(".grade-card img").forEach(function (image) {
        image.addEventListener("error", function () {
            image.hidden = true;
        });
    });
}());