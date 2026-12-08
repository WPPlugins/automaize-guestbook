/**
 * Automaize Guestbook Frontend Scripts
 * Handles image file input preview.
 */
jQuery(document).ready(function($) {

    var $form = $('#automaize-gb-form');
    if (!$form.length) {
        return;
    }

    var $fileInput   = $('#automaize_gb_image_file');
    var $imagePreview = $('#automaize_gb_image_preview');

    if (!$fileInput.length) {
        return;
    }

    $fileInput.on('change', function() {
        var file = this.files[0];

        if (!file) {
            $imagePreview.empty();
            return;
        }

        var reader = new FileReader();
        reader.onload = function(e) {
            $imagePreview.html(
                '<img src="' + e.target.result + '" style="max-width:150px;height:auto;margin-top:8px;display:block;" />'
            );
        };
        reader.readAsDataURL(file);
    });

});
