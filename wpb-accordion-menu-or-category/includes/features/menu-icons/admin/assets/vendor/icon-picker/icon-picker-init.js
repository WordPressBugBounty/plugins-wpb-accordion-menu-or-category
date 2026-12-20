+(function ($) {
    "use strict";

    const { __ } = wp.i18n;

    function debounce(fn, wait) {
        var timeoutId;
        return function () {
            var context = this;
            var args = arguments;
            clearTimeout(timeoutId);
            timeoutId = setTimeout(function () {
                fn.apply(context, args);
            }, wait);
        };
    }

    var iconSetLabels = {
        fa: __("Font Awesome", "wpb-menu-extender"),
    };

    if (WPBean_ME_Admin_Vars.load_themify_icons == 1) {
        iconSetLabels.ti = __("Themify Icons", "wpb-menu-extender");
    }

    $(document).ready(function () {
        $(".wpb-icon-picker").qlIconPicker({
            save: "class",
            iconSets: iconSetLabels,
        });
    });

    /**
     * Search filtering + tooltips + empty state.
     *
     * The class string and tooltip title are computed once per icon
     * up front, and typing toggles a "hidden" class instead of running
     * jQuery fadeIn/fadeOut across up to ~2,000 nodes on every
     * keystroke — that per-node animation queue was the main cause of
     * the picker feeling sluggish.
     */
    $(".wpb-icon-set").each(function () {
        var $set = $(this);
        var $list = $set.find(".wpb_wmca_icons_list");
        var $items = $list.find("li");

        $items.each(function () {
            var cls = this.className || "";
            this.dataset.searchTerm = cls.toLowerCase();
            this.title = $(this).data("class") || "";
        });

        var $empty = $(
            '<li class="wpb-wmca-icon-empty" aria-hidden="true">' +
                __("No icons found", "wpb-menu-extender") +
                "</li>"
        ).appendTo($list);

        var $search = $set.find('input[name="wpb-wmca-icon-search"]');
        $search.attr("placeholder", __("Search icons…", "wpb-menu-extender"));

        $search.on(
            "input",
            debounce(function () {
                var term = this.value.trim().toLowerCase();
                var visible = 0;

                $items.each(function () {
                    var match = term === "" || this.dataset.searchTerm.indexOf(term) !== -1;
                    this.classList.toggle("wpb-wmca-icon-hidden", !match);
                    if (match) {
                        visible++;
                    }
                });

                $empty.toggleClass("wpb-wmca-icon-empty-visible", visible === 0);
            }, 120)
        );
    });

    // Each icon-set prints its own copy of the search box; give every
    // one a unique id so its <label for="..."> actually points at it.
    $(".wpb_wmca_icon_search_box").each(function (index) {
        var id = "wpb-wmca-icon-search-" + index;
        $(this).find("input").attr("id", id);
        $(this).find("label").attr("for", id).addClass("screen-reader-text");
    });

    /**
     * Dialog polish: inject a title header on first open, and relocate
     * the single shared .wpb-icon-picker-close button into the now-open
     * dialog so it can be positioned with plain CSS (it's a body-level
     * sibling in the vendor markup, not nested in the dialog). Moving
     * it doesn't break the vendor plugin's delegated click handler,
     * which is bound on <body> and matches by selector regardless of
     * the element's current parent.
     */
    $("body").on("iconpickershow.queryloop", function (event, mode) {
        if (mode !== "dialog") {
            return;
        }

        var $open = $(".wpb-icon-set.dialog-open");
        if (!$open.length) {
            return;
        }

        var setKey = $open.hasClass("wpb-ti-set") ? "ti" : "fa";

        if (!$open.find(".wpb-icon-picker-header").length) {
            $(
                '<div class="wpb-icon-picker-header"><span class="wpb-icon-picker-title"></span></div>'
            )
                .find(".wpb-icon-picker-title")
                .text(iconSetLabels[setKey] || "")
                .end()
                .prependTo($open);
        }

        $(".wpb-icon-picker-close").appendTo($open);

        $(".wpb-icon-picker a.wpb-launch-icons").removeClass("wpb-icon-tab-active");
        $(".wpb-icon-picker a.wpb-launch-icons[data-icons='" + setKey + "']").addClass(
            "wpb-icon-tab-active"
        );

        var $search = $open.find('input[name="wpb-wmca-icon-search"]');
        window.setTimeout(function () {
            $search.trigger("focus");
        }, 0);
    });

    $(document).on("keydown", function (event) {
        if (event.key === "Escape" && $(".wpb-icon-set.dialog-open").length) {
            $(".wpb-icon-picker-close").trigger("click");
        }
    });

    function wpbeanMePngIconUpload(wrapperSelector) {
        $(wrapperSelector).each(function () {
            const $wrapper = $(this);
            const $iconIdInput = $wrapper.find(".png_icon_id_input");
            const $previewIcon = $wrapper.find(".png-icon-preview img");
            const $uploadButton = $wrapper.find(".upload_png_button");
            const $editButton = $wrapper.find(".edit_svg_icon_button");
            const $removeButton = $wrapper.find(".remove_png_button");

            let icon_file_frame = null;

            if (!$iconIdInput.val() || "0" === $iconIdInput.val()) {
                $removeButton.hide();
            }

            $uploadButton.off("click.iconUpload");
            $editButton.off("click.iconEdit");
            $removeButton.off("click.iconRemove");

            $uploadButton.on("click.iconUpload", function (event) {
                event.preventDefault();

                if (icon_file_frame) {
                    icon_file_frame.open();
                    return;
                }

                icon_file_frame = wp.media({
                    title: __("Select or Upload a PNG/SVG Icon", "wpb-menu-extender"),
                    multiple: false,
                });

                icon_file_frame.on("select", function () {
                    var attachment = icon_file_frame
                        .state()
                        .get("selection")
                        .first()
                        .toJSON();

                    var isSvg =
                        attachment.mime === "image/svg+xml" ||
                        /\.svg$/i.test(attachment.url || "");

                    if (
                        isSvg &&
                        typeof window.wpbeanMeOpenSvgIconEditor === "function"
                    ) {
                        window.wpbeanMeOpenSvgIconEditor(attachment, function (
                            result
                        ) {
                            $iconIdInput.val(result.id);
                            $previewIcon.attr("src", result.url);
                            $removeButton.show();
                            $editButton.show();
                        });
                        return;
                    }

                    var attachment_thumbnail =
                        attachment.sizes &&
                        (attachment.sizes.thumbnail || attachment.sizes.full);

                    $iconIdInput.val(attachment.id);
                    $previewIcon.attr(
                        "src",
                        attachment_thumbnail
                            ? attachment_thumbnail.url
                            : attachment.url
                    );
                    $removeButton.show();
                    $editButton.hide();
                });

                icon_file_frame.open();
            });

            $editButton.on("click.iconEdit", function (event) {
                event.preventDefault();

                if (typeof window.wpbeanMeOpenSvgIconEditor !== "function") {
                    return;
                }

                var currentUrl = $previewIcon.attr("src") || "";

                window.wpbeanMeOpenSvgIconEditor(
                    {
                        id: $iconIdInput.val(),
                        url: currentUrl,
                        filename: currentUrl.split("/").pop(),
                    },
                    function (result) {
                        $iconIdInput.val(result.id);
                        $previewIcon.attr("src", result.url);
                    },
                    "editor"
                );
            });

            $removeButton.on("click.iconRemove", function (event) {
                event.preventDefault();

                $previewIcon.attr("src", WPBean_ME_Admin_Vars.png_placeholder);
                $iconIdInput.val("");
                $removeButton.hide();
                $editButton.hide();

                return false;
            });
        });

        $(document)
            .off("ajaxComplete.iconUpload")
            .on("ajaxComplete.iconUpload", function (event, request, options) {
                if (
                    request &&
                    4 === request.readyState &&
                    200 === request.status &&
                    options.data &&
                    0 <= options.data.indexOf("action=add-tag")
                ) {
                    var res = wpAjax.parseAjaxResponse(
                        request.responseXML,
                        "ajax-response"
                    );
                    if (!res || res.errors) {
                        return;
                    }

                    $(".term-png-icon-upload-wrap").each(function () {
                        const $wrapper = $(this);
                        const $iconIdInput = $wrapper.find(".png_icon_id_input");
                        const $previewIcon = $wrapper.find(".png-icon-preview img");
                        const $removeButton = $wrapper.find(".remove_png_button");

                        $previewIcon.attr("src", WPBean_ME_Admin_Vars.png_placeholder);
                        $iconIdInput.val("");
                        $removeButton.hide();
                    });

                    $("#wpb_wcma_cat_icons").val("");
                }
            });
    }

    wpbeanMePngIconUpload(".term-png-icon-upload-wrap");
    wpbeanMePngIconUpload(".menu-png-icon-upload-wrap");

    /**
     * Per-item Icon Type <select> toggles which of the two
     * .wpb-icon-type-panel blocks (font vs. PNG/SVG) is visible. Delegated
     * on `document`, so it needs no separate re-binding for menu items
     * inserted later by the "menu-item-added" event below — the selector
     * still matches them. Scoped to the nearest ".menu-item-settings" box so
     * toggling one menu item's type doesn't affect any other item's fields
     * on the same nav-menus.php screen; the taxonomy add/edit screens only
     * ever render one icon field set per page load, so no scoping wrapper
     * is needed there.
     */
    $(document).on("change", ".wpb-icon-type-select", function () {
        var $select = $(this);
        var type = $select.val();
        var $scope = $select.closest(".menu-item-settings");

        if (!$scope.length) {
            $scope = $(document);
        }

        $scope.find(".wpb-icon-type-panel").hide();
        $scope.find('.wpb-icon-type-panel[data-type="' + type + '"]').show();
    });

    /**
     * Menu items on nav-menus.php are injected client-side (both "Add to
     * Menu" and reordering-driven re-renders never happen here — only
     * additions do), so the font-icon picker and PNG/SVG upload buttons
     * bound above at document-ready time never see them. WP core fires
     * this event with the newly inserted <li> markup as a jQuery object
     * once it's appended to the menu list.
     */
    $(document).on("menu-item-added", function (event, $menuMarkup) {
        $menuMarkup.find(".wpb-icon-picker").qlIconPicker({
            save: "class",
            iconSets: iconSetLabels,
        });

        wpbeanMePngIconUpload(".menu-png-icon-upload-wrap");
    });

    /**
     * Lets code outside this file (the Navigation block "Menu Icon" panel,
     * src/features/menu-icons/admin/navBlockIcons/) attach the very same
     * picker, with the same icon sets, to a `.wpb-icon-picker` element it
     * creates later.
     */
    window.wpbeanMeIconPicker = {
        sets: iconSetLabels,
        init: function (element) {
            $(element).qlIconPicker({
                save: "class",
                iconSets: iconSetLabels,
            });
        },
    };
})(jQuery);
