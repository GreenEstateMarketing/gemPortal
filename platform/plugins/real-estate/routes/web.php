<?php

use Botble\RealEstate\Http\Controllers\PropertyController;
use Botble\RealEstate\Models\Category;
use Botble\RealEstate\Models\Project;
use Botble\RealEstate\Models\Property;

Route::group(['namespace' => 'Botble\RealEstate\Http\Controllers', 'middleware' => ['web', 'core']], function () {

    Route::get('package/callback', 'GeneralPropertyController@genericPackageCallback')
        ->name('package.callback');

    Route::group([
        'prefix' => BaseHelper::getAdminPrefix() . '/real-estate',
        'middleware' => 'auth',
    ], function () {

        Route::get('settings', [
            'as' => 'real-estate.settings',
            'uses' => 'RealEstateController@getSettings',
        ]);

        Route::post('settings', [
            'as' => 'real-estate.settings.post',
            'uses' => 'RealEstateController@postSettings',
            'permission' => 'real-estate.settings',
        ]);

        Route::get('feature-flags', [
            'as' => 'real-estate.feature-flags',
            'uses' => 'FeatureFlagController@index',
            'permission' => 'real-estate.feature-flags',
        ]);

        Route::post('feature-flags', [
            'as' => 'real-estate.feature-flags.post',
            'uses' => 'FeatureFlagController@update',
            'permission' => 'real-estate.feature-flags',
        ]);

        Route::group(['prefix' => 'properties', 'as' => 'property.'], function () {
            Route::resource('', 'PropertyController')
                ->parameters(['' => 'property'])
                ->except(['create', 'store', 'edit', 'update']);

            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'PropertyController@deletes',
                'permission' => 'property.destroy',
            ]);

            // create/edit are now the wizard - kept under the original route
            // names so the 'property.create'/'property.edit' ACL permission
            // checks in the admin table/menu keep working unchanged.
            Route::get('create', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'show'])
                ->name('create');
            Route::get('{property}/edit', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'show'])
                ->name('edit');

            Route::group(['prefix' => 'wizard', 'as' => 'wizard.'], function () {
                Route::post('upload', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'postUpload'])
                    ->name('upload');
                Route::get('{property?}', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'show'])
                    ->name('show');
                Route::post('{property}/information', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveInformation'])
                    ->name('information');
                // First "Save & Continue" of a new listing - creates the record.
                Route::post('information', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveInformation'])
                    ->name('information.create');
                Route::post('description-preview', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'previewDescription'])
                    ->name('description-preview.create');
                Route::post('{property}/description-preview', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'previewDescription'])
                    ->name('description-preview');
                Route::post('details-form', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'detailsForm'])
                    ->name('details-form.create');
                Route::post('{property}/details-form', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'detailsForm'])
                    ->name('details-form');
                Route::post('{property}/media', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveMedia'])
                    ->name('media');
                Route::post('{property}/finalize', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'finalize'])
                    ->name('finalize');
                Route::get('{property}/choose-agent', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'chooseAgentPlaceholder'])
                    ->name('choose-agent');
                Route::post('{property}/choose-agent', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveAgent'])
                    ->name('save-agent');
                Route::get('{property}/ad-verification', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'adVerificationPlaceholder'])
                    ->name('ad-verification');
                Route::post('{property}/ad-verification/verify-admin', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'verifyByAdmin'])
                    ->name('ad-verification.verify-admin');
                Route::get('{property}/sign-contract', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'signContractPlaceholder'])
                    ->name('sign-contract');
                Route::get('{property}/sign-contract/download/{copy}', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'downloadContract'])
                    ->name('sign-contract.download')
                    ->where('copy', 'member|agent');
                Route::post('{property}/sign-contract/finalize', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'finalizeContract'])
                    ->name('sign-contract.finalize');
                Route::get('{property}/listing-payment', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'listingPaymentPlaceholder'])
                    ->name('listing-payment');
                Route::get('{property}/ad-listing', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'adListing'])
                    ->name('ad-listing');
                Route::post('{property}/status', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'updateStatus'])
                    ->name('update-status');
                Route::post('{property}/moderation-status', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'updateModerationStatus'])
                    ->name('update-moderation-status');
            });
        });

        Route::group(['prefix' => 'documents', 'as' => 'document.'], function () {
            Route::resource('', 'DocumentController')
                ->parameters(['' => 'document']);

            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'DocumentController@deletes',
                'permission' => 'document.destroy',
            ]);
        });

        Route::group(['prefix' => 'templates', 'as' => 'template.'], function () {
            Route::resource('', 'TemplatesController')
                ->parameters(['' => 'template']);

            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'TemplatesController@deletes',
                'permission' => 'template.destroy',
            ]);
        });

        Route::group(['prefix' => 'wanted', 'as' => 'wanted.'], function () {
            // Wanted requests are submitted by visitors on the front end; the
            // admin side only lists, views (read-only form, no Save button)
            // and deletes them - WantedController has no create/store/update,
            // so those resource routes only ever returned a 500.
            Route::resource('', 'WantedController')
                ->parameters(['' => 'wanted'])
                ->except(['create', 'store', 'update']);

            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'WantedController@deletes',
                'permission' => 'wanted.destroy',
            ]);
        });

        Route::group(['prefix' => 'category-documents', 'as' => 'category-document.'], function () {
            Route::resource('', 'CategoryDocumentController')
                ->parameters(['' => 'category-document']);

            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'CategoryDocumentController@deletes',
                'permission' => 'document.destroy',
            ]);
        });

        Route::group(['prefix' => 'currencies', 'as' => 'currencies.'], function () {
            Route::resource('', 'CurrenciesController')
                ->parameters(['' => 'currency']);

            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'CurrenciesController@deletes',
                'permission' => 'currencies.destroy',
            ]);
        });

        Route::group(['prefix' => 'projects', 'as' => 'project.'], function () {
            Route::resource('', 'ProjectController')
                ->parameters(['' => 'project']);

            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'ProjectController@deletes',
                'permission' => 'project.destroy',
            ]);
        });

        Route::group(['prefix' => 'property-features', 'as' => 'property_feature.', 'middleware' => 're.feature-flag:property_features_admin'], function () {
            Route::resource('', 'FeatureController')
                ->parameters(['' => 'property_feature']);

            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'FeatureController@deletes',
                'permission' => 'property_feature.destroy',
            ]);
        });

        Route::group(['prefix' => 'agent-spoken-languages', 'as' => 'agent_spoken_language.'], function () {
            Route::resource('', 'SpokenLanguageController')
                ->parameters(['' => 'agent_spoken_language']);

            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'SpokenLanguageController@deletes',
                'permission' => 'agent_spoken_language.destroy',
            ]);
        });

        Route::group(['prefix' => 'investors', 'as' => 'investor.'], function () {
            Route::resource('', 'InvestorController')
                ->parameters(['' => 'investor']);
            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'InvestorController@deletes',
                'permission' => 'investor.destroy',
            ]);
        });

        Route::group(['prefix' => 'consults', 'as' => 'consult.'], function () {
            Route::resource('', 'ConsultController')
                ->parameters(['' => 'consult'])
                ->except(['create', 'store']);
            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'ConsultController@deletes',
                'permission' => 'consult.destroy',
            ]);
            Route::get('properties/{id}', [
                'as' => 'property.consults',
                'uses' => 'ConsultController@propertyConsults',

            ]);
        });

        Route::group(['prefix' => 'agent-applications', 'as' => 'agent-application.'], function () {
            Route::get('', ['as' => 'index', 'uses' => 'AgentApplicationController@index', 'permission' => 'agent-application.index']);
            Route::get('{id}/edit', ['as' => 'edit', 'uses' => 'AgentApplicationController@edit', 'permission' => 'agent-application.edit']);
            Route::delete('{id}', ['as' => 'destroy', 'uses' => 'AgentApplicationController@destroy', 'permission' => 'agent-application.destroy']);
            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'AgentApplicationController@deletes',
                'permission' => 'agent-application.destroy',
            ]);
            Route::get('{id}/resume', [
                'as' => 'resume',
                'uses' => 'AgentApplicationController@downloadResume',
                'permission' => 'agent-application.index',
            ]);
        });

        Route::group(['prefix' => 'categories', 'as' => 'property_category.', 'middleware' => 're.feature-flag:property_categories_admin'], function () {
            Route::resource('', 'CategoryController')
                ->parameters(['' => 'category']);
            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'CategoryController@deletes',
                'permission' => 'property_category.destroy',
            ]);
        });
        /* Route::get('/', [
             'as'         => 'list',
             'uses'       => 'AccountController@getList',
             'permission' => 'account.index',
         ]);*/
        // Route::group(['prefix' => 'wanted', 'as' => 'wanted.'], function () {
        //     Route::get('/', [
        //         'as' => 'wanted.index',
        //         'uses' => 'WantedController@index',
        //         /*'permission' => 'account.index',*/
        //     ]);
        //     Route::get('/view/{id}', [
        //         'as' => 'view',
        //         'uses' => 'WantedController@view',
        //         /*'permission' => 'account.index',*/
        //     ]);
        //     Route::delete('/destroy/{id}', [
        //         'as' => 'destroy',
        //         'uses' => 'WantedController@destroy',
        //         /*'permission' => 'account.index',*/
        //     ]);

        // });
        //voucher manemnet
        Route::group(['prefix' => 'voucher', 'as' => 'voucher.'], function () {
            /*Route::get('/create/{id}', [
                'as'         => 'create',
                'uses'       => 'VoucherController@create',
                'permission' => 'voucher.create',
            ]);*/
            Route::get('/create', [
                'as' => 'create',
                'uses' => 'VoucherController@create',
                'permission' => 'voucher.create',
            ]);
            Route::post('/create', [
                'as' => 'save',
                'uses' => 'VoucherController@save',
                'permission' => 'voucher.create',
            ]);
            Route::get('/view/{id}', [
                'as' => 'view',
                'uses' => 'VoucherController@view',
                'permission' => 'voucher.view',
            ]);
            Route::get('/edit/{id}', [
                'as' => 'edit',
                'uses' => 'VoucherController@edit',
                'permission' => 'voucher.edit',
            ]);
            Route::post('/edit/{id}', [
                'as' => 'update',
                'uses' => 'VoucherController@update',
                'permission' => 'voucher.edit',
            ]);
            Route::get('/list', [
                'as' => 'list',
                'uses' => 'VoucherController@list',
                'permission' => 'voucher.list',
            ]);
            Route::delete('/destroy/{id}', [
                'as' => 'destroy',
                'uses' => 'VoucherController@destroy',
                'permission' => 'voucher.destroy',
            ]);
            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'VoucherController@deletes',
                'permission' => 'voucher.destroy',
            ]);

        });
        Route::group(['prefix' => 'facilities', 'as' => 'facility.'], function () {
            Route::resource('', 'FacilityController')
                ->parameters(['' => 'facility']);
            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'FacilityController@deletes',
                'permission' => 'facility.destroy',
            ]);
        });

        Route::group(['prefix' => 'accounts', 'as' => 'account.'], function () {

            Route::resource('', 'AccountController')
                ->parameters(['' => 'account']);

            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'AccountController@deletes',
                'permission' => 'account.destroy',
            ]);

            Route::get('list', [
                'as' => 'list',
                'uses' => 'AccountController@getList',
                'permission' => 'account.index',
            ]);

            Route::post('credits/{id}', [
                'as' => 'credits.add',
                'uses' => 'TransactionController@postCreate',
                'permission' => 'account.edit',
            ]);
            // 'agent_area' => AccountController@agent_area removed: that method
            // doesn't exist and nothing links to the route (agent areas are
            // edited on the account form; getAgentAreaList below is the one
            // the map uses).
            // SCRUM-126 follow-up - outline of the chosen location for the
            // agent coverage-area map (OpenStreetMap, cached).
            Route::get('location-boundary', [
                'as' => 'location-boundary',
                'uses' => 'AccountController@locationBoundary',
                'permission' => 'account.index',
            ]);

            Route::get('getAgentAreaList', [
                'as' => 'agent_area_list',
                'uses' => 'AccountController@getAgentInAreas',
                'permission' => 'account.agent_area_list',
            ]);
        });

        Route::group(['prefix' => 'members', 'as' => 'member.'], function () {
            // Members sign up on the front end; the admin side only lists and
            // edits them (MemberTable offers Edit only, no bulk actions).
            // MemberController has no create/store/destroy/deletes, so those
            // routes only ever returned a 500.
            Route::resource('', 'MemberController')
                ->parameters(['' => 'member'])
                ->except(['create', 'store', 'destroy']);
        });


        ////////////package management/////////
        Route::group(['prefix' => 'packages', 'as' => 'package.'], function () {
            Route::resource('', 'PackageController')
                ->parameters(['' => 'package']);
            Route::delete('items/destroy', [
                'as' => 'deletes',
                'uses' => 'PackageController@deletes',
                'permission' => 'package.destroy',
            ]);
        });
        /////////////////Voucer Manement/////////////////////
        Route::group(['prefix' => 'packages', 'as' => 'package.'], function () {
            /* Route::resource('', 'PackageController')
                 ->parameters(['' => 'package']);*/
            /* Route::delete('items/destroy', [
                 'as'         => 'deletes',
                 'uses'       => 'PackageController@deletes',
                 'permission' => 'package.destroy',
             ]);*/
        });

    });


    if (defined('THEME_MODULE_SCREEN_NAME')) {
        Route::group(apply_filters(BASE_FILTER_GROUP_PUBLIC_ROUTE, []), function () {
            Route::get(SlugHelper::getPrefix(Project::class, 'projects'), 'PublicController@getProjects')
                ->name('public.projects');

            Route::get(SlugHelper::getPrefix(Project::class, 'projects') . '/{slug}', 'PublicController@getProject')->name('public.project.show');

            Route::get(SlugHelper::getPrefix(Property::class, 'properties'), 'PublicController@getProperties')
                ->name('public.properties');

            Route::get(
                SlugHelper::getPrefix(Category::class, 'property-category') . '/{slug}',
                'PublicController@getPropertyCategory'
            )
                ->name('public.property-category');

            Route::get(
                SlugHelper::getPrefix(Property::class, 'properties') . '/{slug}',
                'PublicController@getProperty'
            )->name('public.property.show');

            // Printable / save-as-PDF sheet for a public listing.
            Route::get(
                SlugHelper::getPrefix(Property::class, 'properties') . '/{slug}/print',
                'PublicController@getPropertyPrint'
            )->name('public.property.print');

            Route::post('send-consult', 'PublicController@postSendConsult')->name('public.send.consult');
            Route::post('send-post', [\Botble\Contact\Http\Controllers\PublicController::class, 'postSendWanted'])
                ->name('public.send.wanted');

            Route::get('agent-registration', 'AgentApplicationApplyController@create')
                ->name('public.agent-application.create');
            Route::post('agent-registration', 'AgentApplicationApplyController@store')
                ->name('public.agent-application.store');

            Route::get('currency/switch/{code?}', [
                'as' => 'public.change-currency',
                'uses' => 'PublicController@changeCurrency',
            ]);

            // SCRUM-129 - the top bar's area unit picker (per visitor, like currency).
            Route::get('area-unit/switch/{unit}', [
                'as' => 'public.change-area-unit',
                'uses' => 'PublicController@changeAreaUnit',
            ]);

            Route::group(['as' => 'public.account.'], function () {

                Route::group(['middleware' => ['account.guest']], function () {
                    Route::get('login', 'LoginController@showLoginForm')
                        ->name('login');
                    Route::post('login', 'LoginController@login')
                        ->name('login.post');

                    Route::get('register', 'RegisterController@showRegistrationForm')
                        ->name('register');
                    Route::post('register', 'RegisterController@register')
                        ->name('register.post');

                    Route::get('verify', 'RegisterController@getVerify')
                        ->name('verify');

                    Route::get(
                        'password/request',
                        'ForgotPasswordController@showLinkRequestForm'
                    )->name('password.request');
                    Route::post(
                        'password/email',
                        'ForgotPasswordController@sendResetLinkEmail'
                    )->name('password.email');

                    Route::post('password/reset', 'ResetPasswordController@reset')
                        ->name('password.update');

                    Route::get(
                        'password/reset/{token}',
                        'ResetPasswordController@showResetForm'
                    )->name('password.reset');
                });

                Route::group([
                    'middleware' => [
                        setting(
                            'verify_account_email',
                            config('plugins.real-estate.real-estate.verify_email')
                        ) ? 'account.guest' : 'account',
                    ],
                ], function () {
                    Route::get(
                        'register/confirm/resend',
                        'RegisterController@resendConfirmation'
                    )
                        ->name('resend_confirmation');
                    Route::get('register/confirm/{email}', 'RegisterController@confirm')
                        ->name('confirm');
                });
            });

            Route::get('feed/properties', [
                'as' => 'feeds.properties',
                'uses' => 'PublicController@getPropertyFeeds',
            ]);
        });

        Route::group(['middleware' => ['account', 'preventBackHistory'], 'as' => 'public.account.'], function () {
            Route::group(['prefix' => 'account'], function () {

                Route::post('logout', 'LoginController@logout')
                    ->name('logout');

                Route::get('dashboard', [
                    'as' => 'dashboard',
                    'uses' => 'PublicAccountController@getDashboard',
                ]);

                Route::get('notes', [\Botble\RealEstate\Http\Controllers\PropertyNoteController::class, 'index'])
                    ->name('notes');

                Route::get('favourites', [\Botble\RealEstate\Http\Controllers\FavouritePropertyController::class, 'index'])
                    ->name('favourites');

                Route::get('settings', [
                    'as' => 'settings',
                    'uses' => 'PublicAccountController@getSettings',
                ]);

                Route::post('settings', [
                    'as' => 'post.settings',
                    'uses' => 'PublicAccountController@postSettings',
                ]);

                Route::get('security', [
                    'as' => 'security',
                    'uses' => 'PublicAccountController@getSecurity',
                ]);

                Route::put('security', [
                    'as' => 'post.security',
                    'uses' => 'PublicAccountController@postSecurity',
                ]);

                Route::post('avatar', [
                    'as' => 'avatar',
                    'uses' => 'PublicAccountController@postAvatar',
                ]);

                Route::get('packages', [
                    'as' => 'packages',
                    'uses' => 'PublicAccountController@getPackages',
                ]);

                Route::get('transactions', [
                    'as' => 'transactions',
                    'uses' => 'PublicAccountController@getTransactions',
                ]);

            });

            Route::group(['prefix' => 'ajax/accounts'], function () {
                Route::get('activity-logs', [
                    'as' => 'activity-logs',
                    'uses' => 'PublicAccountController@getActivityLogs',
                ]);

                Route::get('transactions', [
                    'as' => 'ajax.transactions',
                    'uses' => 'PublicAccountController@ajaxGetTransactions',
                ]);

                Route::post('upload', [
                    'as' => 'upload',
                    'uses' => 'PublicAccountController@postUpload',
                ]);

                Route::post('upload-from-editor', [
                    'as' => 'upload-from-editor',
                    'uses' => 'PublicAccountController@postUploadFromEditor',
                ]);
            });

            Route::group(['prefix' => 'account/properties', 'as' => 'properties.'], function () {
                Route::resource('', 'AccountPropertyController')
                    ->parameters(['' => 'property'])
                    ->except(['create', 'store', 'edit', 'update']);

                // create/edit are now the wizard - route names kept for
                // backward compatibility (other controllers link to them).
                Route::get('create', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'show'])
                    ->name('create');
                Route::get('{property}/edit', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'show'])
                    ->name('edit');

                Route::post('renew/{id}', [
                    'as' => 'renew',
                    'uses' => 'AccountPropertyController@renew',
                ]);

                Route::group(['prefix' => 'wizard', 'as' => 'wizard.'], function () {
                    Route::get('{property?}', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'show'])
                        ->name('show');
                    Route::post('{property}/information', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveInformation'])
                        ->name('information');
                    // First "Save & Continue" of a new listing - creates the record.
                    Route::post('information', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveInformation'])
                        ->name('information.create');
                    Route::post('description-preview', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'previewDescription'])
                        ->name('description-preview.create');
                    Route::post('{property}/description-preview', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'previewDescription'])
                        ->name('description-preview');
                    Route::post('details-form', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'detailsForm'])
                        ->name('details-form.create');
                    Route::post('{property}/details-form', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'detailsForm'])
                        ->name('details-form');
                    Route::post('{property}/media', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveMedia'])
                        ->name('media');
                    Route::post('{property}/finalize', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'finalize'])
                        ->name('finalize');
                    Route::get('{property}/choose-agent', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'chooseAgentPlaceholder'])
                        ->name('choose-agent');
                    Route::post('{property}/choose-agent', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveAgent'])
                        ->name('save-agent');
                    Route::get('{property}/ad-verification', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'adVerificationPlaceholder'])
                        ->name('ad-verification');
                    Route::post('{property}/ad-verification/verify-agent', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'verifyByAgent'])
                        ->name('ad-verification.verify-agent');
                    Route::post('{property}/ad-verification/comment', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'storeComment'])
                        ->name('ad-verification.comment');
                    Route::get('{property}/sign-contract', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'signContractPlaceholder'])
                        ->name('sign-contract');
                    Route::get('{property}/sign-contract/download/{copy}', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'downloadContract'])
                        ->name('sign-contract.download')
                        ->where('copy', 'member|agent');
                    Route::post('{property}/sign-contract/finalize', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'finalizeContract'])
                        ->name('sign-contract.finalize');
                    Route::get('{property}/listing-payment', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'listingPaymentPlaceholder'])
                        ->name('listing-payment');
                    Route::post('{property}/listing-payment/confirm', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'confirmListingPayment'])
                        ->name('listing-payment.confirm');
                    Route::get('{property}/ad-listing', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'adListing'])
                        ->name('ad-listing');
                });
            });
            //resource
            Route::group(['prefix' => 'account/consults', 'as' => 'consult.'], function () {
                Route::resource('', 'AccountConsultController')
                    ->parameters(['' => 'consult'])
                    ->except(['create', 'store']);
                Route::delete('items/destroy', [
                    'as' => 'deletes',
                    'uses' => 'AccountConsultController@deletes',
                    'permission' => 'account.consult.destroy',
                ]);
                Route::get('properties/{id}', [
                    'as' => 'property.consults',
                    'uses' => 'AccountConsultController@propertyConsults',

                ]);
            });
            Route::group(['prefix' => 'ajax/account'], function () {
                Route::get('packages', 'PublicAccountController@ajaxGetPackages')
                    ->name('ajax.packages');
                Route::put('packages', 'PublicAccountController@ajaxSubscribePackage')
                    ->name('ajax.package.subscribe');
            });

            Route::group(['prefix' => 'account'], function () {
                Route::get('packages/{id}/subscribe', 'PublicAccountController@getSubscribePackage')
                    ->name('package.subscribe');

                Route::get(
                    'packages/{id}/subscribe/callback',
                    'PublicAccountController@getPackageSubscribeCallback'
                )->name('package.subscribe.callback');

                Route::get('packages/callback', 'PublicAccountController@packageCallback')
                    ->name('package.callback');
            });
            Route::group(['prefix' => 'account'], function () {
                Route::get('getConsultCount', 'PublicAccountController@getConsultCount')
                    ->name('account.consult.count');

            });

        });

        Route::get('send-mail-for-payment', [PropertyController::class, 'mailForPayment'])
            ->name('mail-for-payment');

        Route::post('save-buyer-info', [PropertyController::class, 'saveBuyerInfo'])
            ->name('save-buyer-info');

        // Legacy URL, kept as a redirect for any bookmarks/links still pointing at it.
        Route::get('Add-Property', function () {
            return redirect()->route('general-property-wizard.show');
        })->name('general-add-property');

        Route::get('ajax/states', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'getStates'])
            ->name('ajax.states');

        Route::get('ajax/property-cities', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'getCities'])
            ->name('ajax.property-cities');

        Route::group(['prefix' => 'wizard/add-property', 'as' => 'general-property-wizard.'], function () {
            Route::get('{property?}', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'show'])
                ->name('show');
            Route::post('{property}/information', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveInformation'])
                ->name('information');
            // First "Save & Continue" of a new listing - creates the record.
            Route::post('information', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveInformation'])
                ->name('information.create');
            Route::post('description-preview', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'previewDescription'])
                ->name('description-preview.create');
            Route::post('{property}/description-preview', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'previewDescription'])
                ->name('description-preview');
            Route::post('details-form', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'detailsForm'])
                ->name('details-form.create');
            Route::post('{property}/details-form', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'detailsForm'])
                ->name('details-form');
            Route::post('{property}/media', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveMedia'])
                ->name('media');
            Route::post('{property}/finalize', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'finalize'])
                ->name('finalize');
        });

        Route::post('wizard/authenticate-guest', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'authenticateGuest'])
            ->name('general-property-wizard.authenticate');
        //////////////////////////////members////////////////////////
        /// middleware set here for member////////
        Route::get('member-login', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'login'])
            ->name('member.login');
        Route::post('member-login', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'attemptLogin'])
            ->name('login-save');

        Route::get('member-signup', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'register'])
            ->name('member.register');
        Route::post('member-signup', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'createMember'])
            ->name('member.register.save');
        Route::get('/member/verify/{token}', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'verifyMemberEmail'])
            ->name('member.verify');
        Route::get('wanted', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'wanted'])
            ->name('wanted');
        // '/property/{property:name}' => 'PostController@show' (post.show) removed:
        // that controller never existed (since the initial commit), so the URL
        // only ever returned a 500, nothing links to it, and its missing class
        // made `php artisan route:list` crash.
        Route::post('/comment/store', 'CommentController@store')->name('comment.add');
        Route::post('/reply/store', 'CommentController@replyStore')->name('reply.add');

        Route::post('/comment/admin/store', 'CommentController@adminStore')->name('comment.add.admin');
        Route::post('/reply/admin/store', 'CommentController@adminReplyStore')->name('reply.add.admin');
        Route::get('member/agent', [
            'uses' => 'GeneralPropertyController@getAgent',
        ]);
        Route::get('ajax/area_unit_update', [
            'uses' => 'GeneralPropertyController@area_unit_update',
        ]);

        Route::get('ajax/toggle-favourite-property/{propertyId}', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'toggleFavouriteProperty'])
            ->name('toggle-favourite-property');
        Route::get('ajax/favourite-properties/', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'favouriteProperties'])
            ->name('favourite-properties');

        // Property notes (members and agents) - the controller checks both guards.
        Route::post('ajax/property-notes/{property}', [\Botble\RealEstate\Http\Controllers\PropertyNoteController::class, 'save'])
            ->whereNumber('property')
            ->name('property-notes.save');
        Route::delete('ajax/property-notes/{property}', [\Botble\RealEstate\Http\Controllers\PropertyNoteController::class, 'destroy'])
            ->whereNumber('property')
            ->name('property-notes.destroy');



        Route::group(['middleware' => ['preventBackHistory', 'member']], function () {
            Route::get('/member/dashboard', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'dashboard'])
                ->name('member.dashboard');
            Route::get('member/properties', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'properties'])
                ->name('public.member.properties.index');
            Route::get('member/notes', [\Botble\RealEstate\Http\Controllers\PropertyNoteController::class, 'index'])
                ->name('public.member.notes');
            Route::get('member/favourites', [\Botble\RealEstate\Http\Controllers\FavouritePropertyController::class, 'index'])
                ->name('public.member.favourites');
            // create/edit are now the wizard - route names kept for backward
            // compatibility (bookmarks, the renewal-reminder email command).
            Route::get('/member/properties/create', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'show'])->name('public.member.properties.create');
            Route::get('/member/properties/edit/{property}', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'show'])->name('public.member.properties.edit');
            Route::delete('/member/properties/{id}', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'delete_property'])->name('public.member.properties.destroy');

            Route::group(['prefix' => 'member/properties/wizard', 'as' => 'public.member.properties.wizard.'], function () {
                Route::get('{property?}', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'show'])
                    ->name('show');
                Route::post('{property}/information', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveInformation'])
                    ->name('information');
                // First "Save & Continue" of a new listing - creates the record.
                Route::post('information', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveInformation'])
                    ->name('information.create');
                Route::post('description-preview', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'previewDescription'])
                    ->name('description-preview.create');
                Route::post('{property}/description-preview', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'previewDescription'])
                    ->name('description-preview');
                Route::post('details-form', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'detailsForm'])
                    ->name('details-form.create');
                Route::post('{property}/details-form', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'detailsForm'])
                    ->name('details-form');
                Route::post('{property}/media', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveMedia'])
                    ->name('media');
                Route::post('{property}/finalize', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'finalize'])
                    ->name('finalize');
                Route::get('{property}/choose-agent', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'chooseAgentPlaceholder'])
                    ->name('choose-agent');
                Route::post('{property}/choose-agent', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'saveAgent'])
                    ->name('save-agent');
                Route::get('{property}/ad-verification', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'adVerificationPlaceholder'])
                    ->name('ad-verification');
                Route::post('{property}/ad-verification/comment', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'storeComment'])
                    ->name('ad-verification.comment');
                Route::get('{property}/sign-contract', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'signContractPlaceholder'])
                    ->name('sign-contract');
                Route::get('{property}/sign-contract/download/{copy}', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'downloadContract'])
                    ->name('sign-contract.download')
                    ->where('copy', 'member|agent');
                Route::post('{property}/sign-contract/finalize', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'finalizeContract'])
                    ->name('sign-contract.finalize');
                Route::get('{property}/listing-payment', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'listingPaymentPlaceholder'])
                    ->name('listing-payment');
                Route::post('{property}/listing-payment/confirm', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'confirmListingPayment'])
                    ->name('listing-payment.confirm');
                Route::get('{property}/ad-listing', [\Botble\RealEstate\Http\Controllers\PropertyWizardController::class, 'adListing'])
                    ->name('ad-listing');
            });
            Route::post('/member/logout', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'logout'])->name('public.member.logout');

            Route::get('ajax/member/activity-logs', [
                'as' => 'activity-logs',
                'uses' => 'GeneralPropertyController@getActivityLogs',
            ]);

            Route::post(
                'checkout-discount-apply',
                [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'postcheckout']
            )
                ->name('public.member.package.postcheckout-discount');
            Route::get(
                '/term-conditions',
                [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'term_conditions'],
            )->name('gem.terms');
            Route::get('/term-conditions/{file}', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'term_conditions'])->name('gem.terms.download');

            ///////////////member account settings/////

            Route::get('member/settings', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'getSettings'])->name('member.settings');
            Route::post('member/settings', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'postSettings'])->name('public.member.post.settings');
            Route::get('member/security', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'getSecurity'])->name('public.member.security');
            Route::put('member/security', [\Botble\RealEstate\Http\Controllers\GeneralPropertyController::class, 'postSecurity'])->name('public.member.post.security');
            ////////packages//////
            Route::get('member/packages', [

                'uses' => 'GeneralPropertyController@getPackages',
            ])->name('public.member.packages');
            Route::group(['prefix' => 'ajax/member'], function () {
                Route::get('packages', 'GeneralPropertyController@ajaxGetPackages')
                    ->name('public.member.ajax.packages');
                Route::put('packages', 'GeneralPropertyController@ajaxSubscribePackage')
                    ->name('public.member.ajax.package.subscribe');
            });
            Route::get('member/transactions', [
                'uses' => 'GeneralPropertyController@ajaxGetTransactions',
            ])->name('public.member.ajax.transaction');

            Route::get('member/packages/{id}/subscribe', 'GeneralPropertyController@getSubscribePackage')
                ->name('public.member.package.subscribe');

            Route::get('member/packages/callback', 'GeneralPropertyController@packageCallback')
                ->name('public.member.package.callback');

            Route::get('member/packages/notify', 'GeneralPropertyController@packageNotify')
                ->name('public.member.package.notify');

            Route::post('member/packages/discount', 'GeneralPropertyController@discountPackage')
                ->name('public.member.package.discount');

            Route::get(
                'packages/{id}/subscribe/callback',
                'GeneralPropertyController@getPackageSubscribeCallback'
            )
                ->name('public.member.package.subscribe.callback');
            Route::get(
                'checkout/{id}',
                'GeneralPropertyController@checkout'
            )
                ->name('public.member.package.checkout');
            Route::post(
                'checkout',
                'GeneralPropertyController@postcheckout'
            )
                ->name('public.member.package.postcheckout');

            Route::post('/member/rate', 'GeneralPropertyController@rateSave')->name('member.rate.save');


            /* Route::get('member/agent', 'GeneralPropertyController@getAgent')->name('member.agent.data');*/

        });
        Route::group(['prefix' => 'ajax/member'], function () {


            Route::post('upload', [
                'as' => 'public.member.upload',
                'uses' => 'GeneralPropertyController@postUpload',
            ]);
        });
    }

});

