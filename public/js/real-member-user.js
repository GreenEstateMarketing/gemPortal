///////////////agent list//////////////

$(window).on("load", function () {
  $("#city_id").select2();

  $("#city_area_id").select2();
  $("#location_input").select2();
  // Handler for .load() called.

  // $(".first_sub-category").trigger("click");
  /*if(window.location.pathname=="/Add-Property")
    {
        $("body").css("background","#26282b");
    }*/
  function agent_list() {
    var latitude = $("#latitude").val();
    var longitude = $("#longitude").val();
    $.ajax({
      url: "/api/v1/agent-list",
      type: "get",
      dataType: "json",
      data: {
        longitude: longitude,
        latitude: latitude,
      },
      success: function (response) {
        $("#dropdown-menu-member").empty();
        //$("#dropdown-menu-member").append(');
        $("#dropdown-menu-member").append(
          '<input type="text" placeholder="Search.." class="form-control" id="myInput" onKeyUp="filterFunction()">',
        );

        if (response.length > 0) {
          $.each(response, function (key, value) {
            console.log(value.img_src);
            if (value.rating) {
              $("#dropdown-menu-member").append(
                '<li class="dropdown-item" data-agent-id="' +
                  value.id +
                  '"><img src="' +
                  value.img_src.encoded +
                  '" width="50px" height="50px" class="br-100 v-mid mr1">  ' +
                  value.first_name +
                  " " +
                  value.last_name +
                  " (" +
                  value.rating +
                  '<i class="fa fa-star" style="color:#f3a54a" aria-hidden="true"></i>)</li>',
              );
            } else {
              $("#dropdown-menu-member").append(
                '<li class="dropdown-item"  data-agent-id="' +
                  value.id +
                  '"><img src="' +
                  value.img_src.encoded +
                  '" width="50" height="50"  class="br-100 v-mid mr1">  ' +
                  value.first_name +
                  "  " +
                  value.last_name +
                  " </li>",
              );
            }
            //       $("#agent_list").append('  <img src="/themes/real-scout/images/team01.jpeg" class="br-100 v-mid mr-1" style="width: 30px;"><option value='+value.id+'>'+value.first_name+' ('+value.rating+')</option>');
            // else
            //     $("#agent_list").append(' <img src="/themes/real-scout/images/team01.jpeg" class="br-100 v-mid mr-1" style="width: 30px;"><option value='+value.id+'>'+value.first_name+'</option>');
          });
        } else {
          $("#dropdown-menu-member").append(
            '<li class="dropdown-item disabled" disabled="disabled">No Agent Found in this Area</li>',
          );
        }
      },
    });
  }

  agent_list();

  $("#latitude").on("change", function () {
    agent_list();
  });
});
$(document).ready(function () {
  var member_status = $("input[name='member_status']:checked").val();
  $.ajax({
    type: "get",
    url: "/api/v1/get-term-conditions",
    /* processData: false,
         contentType: false,*/
    dataType: "json",
    async: false,
    success: function (data) {
      $("#term_condition_body").html(data.html);
    },
  });
  $(".dropdown-item").on("click", function () {});

  $(document).on("click", ".custom-select-agent", function (event) {
    $("#text_agent").html("Agent List");
    $(".custom-select-agent").addClass("d-none");
    $(".agent-detail").addClass("d-none");
    $("#agent_list").val("");
  });

  $(document).on("click", "#dropdown-menu-member li", function (event) {
    var btnObj = $(this).parent().siblings("button");
    $("#text_agent").html($(this).text());
    //$(btnObj+" <span class='close_btn'>").html($(this).text());
    $(".custom-select-agent").removeClass("d-none");
    $("#agent_list").val($(this).attr("data-agent-id"));
    $(".show_contact_detail").addClass("d-none");
    if ($(this).attr("data-agent-id") == "") {
      alert("no id found");
      $(".agent-detail").addClass("d-none");
    } else {
      $("input[name='author_id_hidden']").val($(this).attr("data-agent-id"));
      $.ajax({
        url: "/api/v1/agent-data",
        type: "get",
        dataType: "json",
        data: {
          id: $(this).attr("data-agent-id"),
        },
        async: false,
        success: function (response) {
          if (response.phone == null) {
            $(".showContact").css("display", "none");
          } else {
            $(".showContact").css("display", "block");
          }
          $(".agent-image").attr("src", response.avatar_url.encoded);
          $("#agent_name").text(response.first_name + " " + response.last_name);
          $("#agent_email").text(response.email);
          $("#agent_desc").html(response.description);
          $("#agent_no").html(response.phone);
          $(".agent-detail").removeClass("d-none");
        },
      });
    }
  });
  $("#modal_terms").on("click", function () {
    if ($("input[name='modal_terms']:checked")) {
      $("#terms").prop("checked", true);
      $("#exampleModal").modal("hide");
      $(document.body).removeClass("modal-open");
      $(".modal-backdrop").remove();
    } else {
    }
  });
  $.validator.addMethod(
    "notZero",
    function (value, element) {
      return value !== "0";
    },
    "Please select an option.",
  );
});

///////on change to get agent data///
$(".dropdown-item").change(function (e) {
  $(".show_contact_detail").addClass("d-none");
  if ($(this).attr("data-agent-id") == "") {
    $(".agent-detail").addClass("d-none");
  } else {
    $.ajax({
      url: "/api/v1/agent-data",
      type: "get",
      dataType: "json",
      data: {
        id: $(this).attr("data-agent-id"),
      },
      async: false,
      success: function (response) {
        if (response.phone == null) {
          $(".showContact").css("display", "none");
        } else {
          $(".showContact").css("display", "block");
        }
        $("#agent_name").text(response.first_name + " " + response.last_name);
        $("#agent_email").text(response.email);
        $("#agent_desc").html(response.description);
        $("#agent_no").html(response.phone);
        $(".agent-detail").removeClass("d-none");
      },
    });
  }
});

//==============================================================
// Validation Helpers
//==============================================================

function scrollToElement(element) {
  $("html, body").animate(
    {
      scrollTop: element.offset().top - 120,
    },
    500,
  );
}

function removeErrors() {
  $(".validation").remove();
  $(".validation_login").remove();
  $(".validation_register").remove();
}

function showError(element, message, cls = "validation") {
  removeErrors();

  element.after('<ul class="' + cls + '"><li>' + message + "</li></ul>");

  scrollToElement(element);

  return false;
}

function validateRequiredInput(selector, message) {
  var el = $(selector);

  if (!el.length) return true;

  if ($.trim(el.val()) == "") {
    return showError(el, message);
  }

  return true;
}

function validateSelect2(selector, message) {
  var el = $(selector);

  if (!el.length) return true;

  if (el.val() == "" || el.val() == null || el.val() == "0") {
    $(".validation").remove();

    el.next(".select2").after(
      '<ul class="validation"><li>' + message + "</li></ul>",
    );

    scrollToElement(el.next(".select2"));

    return false;
  }

  return true;
}

function validateDropzone() {
  var value = $("input[name='images']").val();

  if (!value || value === "" || value === "[]") {
    $(".validation").remove();

    $(".dz-message.member").after(
      '<ul class="validation"><li>Please upload at least one property image.</li></ul>',
    );

    scrollToElement($("#multiple-upload"));

    return false;
  }

  return true;
}

function validateDocuments() {
  console.log("validateDocuments() called");

  $(".validation").remove();

  var valid = true;

  $("input[name='documents[]']").each(function (index) {
    console.log("Document", index + 1, "files:", this.files.length);

    if ($(this).data("required") == "required") {
      if (this.files.length === 0) {
        console.log("Missing document", index + 1);

        $(this).after(
          '<ul class="validation"><li>This document is required.</li></ul>',
        );

        scrollToElement($(this));

        valid = false;

        return false;
      }
    }
  });

  console.log("Returning:", valid);

  return valid;
}

//==============================================================
// Submit
//==============================================================

$("#btnSave").click(function (e) {
  console.log("REAL MEMBER USER JS CLICK HANDLER");

  $(window).off("beforeunload");
  e.preventDefault();

  removeErrors();

  let errors = [];
  let firstErrorElement = null;

  //----------------------------------------------------------
  // Helper
  //----------------------------------------------------------

  function addError(element, message) {
    element = $(element);

    if (!element.length) {
      return;
    }

    errors.push({
      element: element,
      message: message,
    });

    if (!firstErrorElement) {
      firstErrorElement = element;
    }
  }

  //----------------------------------------------------------
  // Property Information
  //----------------------------------------------------------

  // Title
  if ($.trim($("#name").val()) === "") {
    addError("#name", "Title is required");
  }

  // Country
  if (!$("#country_id").val()) {
    addError("#country_id", "Please select Country");
  }

  // State
  if (!$("#state_id").val()) {
    addError("#state_id", "Please select State");
  }

  // City
  if (!$("#city_id").val()) {
    addError("#city_id", "Please select City");
  }

  // City Area
  if (!$("#city_area_id").val()) {
    addError("#city_area_id", "Please select City Area");
  }

  // Property Images
  if (!validateDropzone()) {
    addError(".dz-message.member", "Please upload Property Images.");
  }

  // Property Location
  if (
    $.trim($("#location").val()) === "" ||
    $("#latitude").val() === "" ||
    $("#longitude").val() === ""
  ) {
    addError("#location", "Please select Property Location.");
  }

  // Required Documents
  $("input[name='documents[]']").each(function () {
    if ($(this).data("required") === "required") {
      if ($(this).val() === "" && $(this).prev().attr("data-src") === "") {
        addError(this, "This document is required.");
      }
    }
  });

  // Area
  if ($("#square").val().replace(/,/g, "").trim() === "") {
    addError("#square", "Area is required");
  }

  // Price
  if ($("#price-number").val().replace(/,/g, "").trim() === "") {
    addError("#price-number", "Price is required");
  }

  //----------------------------------------------------------
  // Member Validation
  //----------------------------------------------------------

  var member_status = $("input[name='member_status']:checked").val();

  if (member_status === "existing_user") {
    // Email
    var email = $("#email").val().trim();

    if (email === "") {
      addError("#email", "Email is required");
    } else {
      var emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

      if (!emailPattern.test(email)) {
        addError("#email", "Please enter a valid email address.");
      }
    }

    // Password
    if ($("#password").val().trim() === "") {
      addError("#password", "Password is required");
    }
  }

  if (member_status === "new_user") {
    // Full Name
    if ($("#full_name").val().trim() === "") {
      addError("#full_name", "Full Name is required");
    }

    // Email
    var newEmail = $("#new_email").val().trim();

    if (newEmail === "") {
      addError("#new_email", "Email is required");
    } else {
      var newEmailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

      if (!newEmailPattern.test(newEmail)) {
        addError("#new_email", "Please enter a valid email address.");
      }
    }

    // Mobile
    var mobile = $("#mobile_number").val().trim();

    if (mobile === "") {
      addError("#mobile_number", "Mobile Number is required");
    } else if (!/^\+[1-9]\d{7,14}$/.test(mobile)) {
      addError(
        "#mobile_number",
        "Please enter a valid international mobile number.",
      );
    }

    // Password
    if ($("#new_password").val().trim() === "") {
      addError("#new_password", "Password is required");
    }
  }

  //----------------------------------------------------------
  // Terms
  //----------------------------------------------------------

  if (!$("#terms").is(":checked")) {
    addError("#terms", "Please accept GREEN PROPERTIES Terms & Conditions.");
  }

  //----------------------------------------------------------
  // RENDER ALL ERRORS
  //----------------------------------------------------------

  if (errors.length > 0) {
    errors.forEach(function (error) {
      renderValidationError(error.element, error.message);
    });

    // Scroll ONLY once
    if (firstErrorElement) {
      scrollToElement(firstErrorElement);
    }

    return;
  }

  //----------------------------------------------------------
  // Passed Validation
  //----------------------------------------------------------

  $(".fa-spinner").removeClass("d-none");

  var price = $("#price-number").val();
  var setprice = price.replace(",", "");

  var form = $("#form_member")[0];
  var formData = new FormData(form);

  formData.append("price", setprice);

  var email = $("#email").val();
  var password = $("#password").val();

  var name = $("#full_name").val();
  var new_email = $("#new_email").val();
  var new_password = $("#new_password").val();
  var mobile_number = $("#mobile_number").val();

  if (member_status === "existing_user") {
    formData.append("email", email);
    formData.append("password", password);
  }

  if (member_status === "new_user") {
    formData.append("member_status", "new_user");
    formData.append("full_name", name);
    formData.append("new_email", new_email);
    formData.append("mobile_number", mobile_number);
    formData.append("new_password", new_password);
  }

  formData.append("terms", true);

  $.ajax({
    type: "POST",
    url: "/member-property-save",
    processData: false,
    contentType: false,
    dataType: "json",
    data: formData,

    success: function (data) {
      $(".fa-spinner").addClass("d-none");

      if ($.isEmptyObject(data.error)) {
        setTimeout(function () {
          $(".print-error-msg").fadeOut(1500);
        }, 4000);
      } else {
        printErrorMsg(data.error);
      }

      function printErrorMsg(msg) {
        $(".print-error-msg").find("ul").html("");
        $(".print-error-msg").show();

        $.each(msg, function (key, value) {
          $(".print-error-msg")
            .find("ul")
            .append("<li>" + value + "</li>");
        });
      }

      if (data.status) {
        $(window).off("beforeunload");
        window.location.href = "/member/properties";
      } else {
        Swal.fire({
          title: data.message,
          text: "",
          icon: "error",
        });
      }
    },

    error: function (xhr) {
      $(".fa-spinner").addClass("d-none");

      removeErrors();

      if (!xhr.responseJSON || !xhr.responseJSON.errors) {
        return;
      }

      var serverErrors = xhr.responseJSON.errors;
      var firstServerError = null;

      function addServerError(element, message) {
        if (!firstServerError) {
          firstServerError = $(element);
        }

        renderValidationError(element, message);
      }

      $.each(serverErrors, function (key, messages) {
        var message = messages[0];

        switch (key) {
          case "name":
            addServerError("#name", message);
            break;

          case "country_id":
            addServerError("#country_id", message);
            break;

          case "state_id":
            addServerError("#state_id", message);
            break;

          case "city_id":
            addServerError("#city_id", message);
            break;

          case "city_area_id":
            addServerError("#city_area_id", message);
            break;

          case "images":
            addServerError(".dz-message.member", message);
            break;

          case "location":
            addServerError("#location", message);
            break;

          case "square":
            addServerError("#square", message);
            break;

          case "price":
            addServerError("#price-number", message);
            break;

          case "email":
            addServerError("#email", message);
            break;

          case "password":
            addServerError("#password", message);
            break;

          case "full_name":
            addServerError("#full_name", message);
            break;

          case "new_email":
            addServerError("#new_email", message);
            break;

          case "mobile_number":
            addServerError("#mobile_number", message);
            break;

          case "new_password":
            addServerError("#new_password", message);
            break;

          default:
            break;
        }
      });

      //------------------------------------------------------
      // Documents
      //------------------------------------------------------

      $("input[name='documents[]']").each(function () {
        if ($(this).data("required") === "required") {
          if ($(this).val() === "" && $(this).prev().attr("data-src") === "") {
            addServerError(this, "This document is required.");
          }
        }
      });

      //------------------------------------------------------
      // Scroll ONCE
      //------------------------------------------------------

      if (firstServerError) {
        scrollToElement(firstServerError);
      }
    },
  });
});

function renderValidationError(element, message) {
  element = $(element);

  if (!element.length) {
    return;
  }

  // Remove only the validation belonging to THIS element.
  element.next(".validation").remove();

  element.parent().find("> .validation").remove();

  // Select2
  if (element.hasClass("select2-hidden-accessible")) {
    element
      .next(".select2")
      .after('<ul class="validation"><li>' + message + "</li></ul>");

    return;
  }

  // Terms checkbox
  if (element.attr("id") === "terms") {
    element
      .parent()
      .append('<ul class="validation"><li>' + message + "</li></ul>");

    return;
  }

  // Dropzone
  if (element.hasClass("dz-message")) {
    element.after('<ul class="validation"><li>' + message + "</li></ul>");

    return;
  }

  // Normal input
  element.after('<ul class="validation"><li>' + message + "</li></ul>");
}

$(".preview-image-wrapper img").each(function () {
  var img = $(this)
    .attr("src")
    .substring($(this).attr("src").lastIndexOf("/") + 1);
  $(this).attr("src", "/storage/documents/" + img); // Set herf value
});

function open_div(ob) {
  if (ob.value == "new_user") {
    $(".new_user").css("display", "block");
    $(".existing_user").css("display", "none");
    $(".existing_user :input").attr("disabled", true);
    $(".new_user :input").attr("disabled", false);
    $("#validation_login").empty();
    $("#validation").empty();
  }
  if (ob.value == "existing_user") {
    $(".existing_user").css("display", "block");
    $(".new_user").css("display", "none");
    $(".new_user :input").attr("disabled", true);
    $(".existing_user :input").attr("disabled", false);
    $(".new_user :input").attr("disabled", true);
    $("#validation_register").empty();
    $("#validation").empty();
  }
}

$(".showContact").click(function () {
  $(".show_contact_detail").removeClass("d-none");
});
// ---------------------------------------------------------------
// Rate Agent dialog (partial: themes/real-scout/partials/property-rating).
// Opens from the Operations column, submits via ajax to POST /member/rate,
// then closes, refreshes just the table (no page reload) and shows a
// bottom-right flash message (Botble toastr).
// ---------------------------------------------------------------
(function () {
  var $modal = $("#ratingModal");
  if (!$modal.length) {
    return;
  }

  var captions = {};
  try {
    captions = JSON.parse($modal.attr("data-captions") || "{}");
  } catch (e) {}
  var defaultCaption = $modal.attr("data-caption-default") || "";

  function setCaption(value) {
    $("#rate_caption").text(value ? captions[value] || "" : defaultCaption);
  }

  function resetRateForm() {
    var form = $("#rateform")[0];
    if (form) {
      form.reset();
    }
    $("#rate_error").prop("hidden", true);
    $("#rate_count").text("0");
    $("#rate_send").prop("disabled", false).removeClass("is-loading");
    $("#rate_property_name").prop("hidden", true).text("");
    $("#agent_name").text("");
    $("#agent_img").prop("hidden", true).attr("src", "");
    $("#agent_initials").prop("hidden", false).text("");
    setCaption(0);
  }

  function refreshTable() {
    var $table = $("#plugins-real-estate-properties");
    if ($table.length && $.fn.DataTable && $.fn.DataTable.isDataTable($table)) {
      // keep the current page and sort; only the data is re-fetched
      $table.DataTable().ajax.reload(null, false);
    }
  }

  function notify(type, message) {
    if (window.Botble) {
      if (type === "success") {
        Botble.showSuccess(message);
      } else {
        Botble.showError(message);
      }
    }
  }

  $("#plugins-real-estate-properties").on("click", ".rate_modal", function () {
    var $link = $(this);
    var propertyId = $link.attr("data-property-id");
    var authorId = $link.attr("data-author_id");

    resetRateForm();
    $("#property_id").val(propertyId);
    $("#agent_id").val(authorId);

    // The table row (or, for a collapsed row, the row above its expanded
    // details) holds the property name.
    var $row = $link.closest("tr");
    if ($row.hasClass("child")) {
      $row = $row.prev("tr");
    }
    var propertyName = $.trim($row.find("td.column-key-name").first().text());
    if (propertyName) {
      $("#rate_property_name").text(propertyName).prop("hidden", false);
    }

    $.ajax({
      type: "get",
      url: "/member/agent?id=" + authorId,
      dataType: "json",
      success: function (data) {
        if (!data || !data.status) {
          return;
        }
        var name = $.trim((data.data.fname || "") + " " + (data.data.lname || ""));
        $("#agent_name").text(name);
        $("#agent_initials").text(name ? name.charAt(0).toUpperCase() : "");
        if (data.data.avatar) {
          $("#agent_img")
            .attr("src", data.data.avatar)
            .prop("hidden", false);
          $("#agent_initials").prop("hidden", true);
        }
      },
      error: function (xhr, status, error) {
        console.error("Could not load the agent:", status, error);
      },
    });

    $modal.modal("show");
  });

  // Star caption follows hover and selection
  $modal.on("mouseenter", ".rate-dialog__stars label", function () {
    setCaption($(this).attr("data-value"));
  });
  $modal.on("mouseleave", ".rate-dialog__stars", function () {
    setCaption($("input[name='rating']:checked").val() || 0);
  });
  $modal.on("change", "input[name='rating']", function () {
    $("#rate_error").prop("hidden", true);
    setCaption($(this).val());
  });
  $modal.on("input", "#comment", function () {
    $("#rate_count").text(this.value.length);
  });
  $modal.on("hidden.bs.modal", resetRateForm);

  $("#rate_send").on("click", function () {
    var $btn = $(this);
    var checked = $("input[name='rating']:checked");

    if (!checked.length) {
      $("#rate_error").prop("hidden", false);
      return;
    }

    $btn.prop("disabled", true).addClass("is-loading");

    $.ajax({
      type: "POST",
      url: "/member/rate",
      processData: false,
      contentType: false,
      dataType: "json",
      data: new FormData($("#rateform")[0]),
    })
      .done(function (res) {
        $modal.modal("hide");
        if (res && res.status) {
          notify("success", $modal.attr("data-text-saved") || res.message);
        } else {
          notify("error", (res && res.message) || $modal.attr("data-text-failed"));
        }
        refreshTable();
      })
      .fail(function () {
        $modal.modal("hide");
        notify("error", $modal.attr("data-text-failed"));
        refreshTable();
      })
      .always(function () {
        $btn.prop("disabled", false).removeClass("is-loading");
      });
  });
})();

// $('#mobile_number').keydown(function () {

//     //allow  backspace, tab, ctrl+A, escape, carriage return
//     if (event.keyCode == 8 || event.keyCode == 9 ||
//         event.keyCode == 27 || event.keyCode == 13 ||
//         (event.keyCode == 65 && event.ctrlKey === true))
//         return;
//     if ((event.keyCode < 48 || event.keyCode > 57))
//         event.preventDefault();

// });

//==============================================================
// Remove validation automatically when user fixes a field
//==============================================================

// Normal text inputs
$(document).on(
  "input",
  "input[type='text'], input[type='email'], input[type='password'], textarea",
  function () {
    $(this).next(".validation").remove();
    $(this).next(".validation_login").remove();
    $(this).next(".validation_register").remove();
  },
);

// Select2 fields
$("#city_id, #city_area_id").on("change", function () {
  $(this).next(".select2").next(".validation").remove();
});

// Location
$("#location").on("input", function () {
  $(this).next(".validation").remove();
});

// Area
$("#square").on("input", function () {
  $(this).next(".validation").remove();
});

// Price
$("#price-number").on("input", function () {
  $(this).next(".validation").remove();
});

// Property Images (Dropzone)
if (typeof Dropzone !== "undefined") {
  Dropzone.forElement(".dropzone").on("success", function () {
    $(".dz-message.member").next(".validation").remove();
  });
}

// Required Documents
$("input[name='documents[]']").on("change", function () {
  $(this).next(".validation").remove();
});

// Terms
$("#terms").on("change", function () {
  $("#terms").parent().find(".validation").remove();
});

// Existing User
$("#email,#password").on("input", function () {
  $(this).next(".validation").remove();
});

// New User
$("#full_name,#new_email,#mobile_number,#new_password").on(
  "input",
  function () {
    $(this).next(".validation").remove();
  },
);
function filterFunction() {
  var input, filter, ul, li, a, i;
  input = document.getElementById("myInput");
  filter = input.value.toUpperCase();
  div = document.getElementById("dropdown-menu-member");
  a = div.getElementsByTagName("li");

  for (i = 0; i < a.length; i++) {
    txtValue = a[i].textContent || a[i].innerText;

    if (txtValue.toUpperCase().indexOf(filter) > -1) {
      a[i].style.display = "";
    } else {
      a[i].style.display = "none";
    }
  }
}
$(window).on("load", function () {
  var validator = $(".custom_form").data("validator");

  if (validator) {
    // Validate the hidden images field
    validator.settings.ignore = ":hidden:not([name='images'])";

    // Remove the remote validation that causes the "Whoops..." message
    if (validator.settings.rules.images) {
      delete validator.settings.rules.images.laravelValidationRemote;
    }
  }
  if (!validator) {
    console.log("Validator not ready");
    return;
  }

  validator.focusInvalid = function () {
    if (!this.errorList.length) return;

    var first = $(this.errorList[0].element);

    if (first.attr("name") === "images") {
      first = $("#multiple-upload");
    }

    $("html, body").animate(
      {
        scrollTop: first.offset().top - 120,
      },
      500,
    );
  };

  console.log("focusInvalid overridden");
});
$(document).on("submit", ".custom_form", function (e) {
  // Only intercept the member property form
  if ($(this).attr("action").indexOf("/member/properties/create") === -1) {
    return true;
  }

  console.log("Member form intercepted");

  removeErrors();

  if (!validateDropzone()) {
    e.preventDefault();
    return false;
  }

  if (!validateDocuments()) {
    e.preventDefault();
    return false;
  }
});
$(document).ready(function () {
  // Load States
  $("#country_id").on("change", function () {
    let countryId = $(this).val();

    $("#state_id").html('<option value="">Loading...</option>');
    $("#city_id").html('<option value="">Select State First</option>');
    $("#city_area_id").html('<option value="">Select City Area</option>');

    if (!countryId) {
      $("#state_id").html('<option value="">Select Country First</option>');
      return;
    }

    $.get(
      "/ajax/states",
      {
        country_id: countryId,
      },
      function (data) {
        let options = '<option value="">Select State</option>';

        $.each(data, function (index, state) {
          options +=
            '<option value="' + state.id + '">' + state.name + "</option>";
        });

        $("#state_id").html(options);
      },
    ).fail(function (xhr) {
      console.log(xhr.responseText);
      alert("Unable to load states.");
    });
  });

  // Load Cities
  $("#state_id").on("change", function () {
    let stateId = $(this).val();

    $("#city_id").html('<option value="">Loading...</option>');
    $("#city_area_id").html('<option value="">Select City Area</option>');

    if (!stateId) {
      $("#city_id").html('<option value="">Select State First</option>');
      return;
    }

    // CHANGED ROUTE HERE
    $.get(
      "/ajax/property-cities",
      {
        state_id: stateId,
      },
      function (data) {
        let options = '<option value="">Select City</option>';

        $.each(data, function (index, city) {
          options +=
            '<option value="' + city.id + '">' + city.name + "</option>";
        });

        $("#city_id").html(options);
      },
    ).fail(function (xhr) {
      console.log(xhr.responseText);
      alert("Unable to load cities.");
    });
  });
});
