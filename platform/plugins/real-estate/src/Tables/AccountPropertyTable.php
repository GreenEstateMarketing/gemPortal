<?php

namespace Botble\RealEstate\Tables;

use Botble\RealEstate\Models\Account;
use Botble\RealEstate\Models\Consult;
use Html;
use Illuminate\Support\Arr;
use RvMedia;

class AccountPropertyTable extends PropertyTable
{
    /**
     * @var bool
     */
    public $hasActions = false;

    /**
     * @var bool
     */
    public $hasCheckbox = false;

    /**
     * Display ajax response.
     *
     * @return \Illuminate\Http\JsonResponse
     *
     * @since 2.1
     */
    public function ajax(): \Illuminate\Http\JsonResponse
    {
        $accountId = auth('account')->user()->getAuthIdentifier();

        $unreadConsultCounts = Consult::selectRaw('re_consults.property_id, count(*) as cnt')
            ->join('re_properties', 're_consults.property_id', '=', 're_properties.id')
            ->where('re_properties.author_id', $accountId)
            ->where('re_properties.author_type', Account::class)
            ->where('re_consults.status', 'unread')
            ->groupBy('re_consults.property_id')
            ->pluck('cnt', 're_consults.property_id');

        $data = $this->table
            ->eloquent($this->query())
            ->editColumn('name', function ($item) {
                return Html::link(route('public.account.properties.wizard.show', ['property' => $item->id]), $item->name);
            })
            ->editColumn('image', function ($item) {
                return Html::image(RvMedia::getImageUrl($item->image, 'thumb', false, RvMedia::getDefaultImage()),
                    $item->name, ['width' => 50]);
            })
            ->editColumn('checkbox', function ($item) {
                return $this->getCheckbox($item->id);
            })
            ->editColumn('created_at', function ($item) {
                return \BaseHelper::formatDate($item->created_at);
            })
            ->editColumn('expire_date', function ($item) {
                if ($item->submission_status === 'draft' || ! $item->expire_date) {
                    return '-';
                }

                if ($item->never_expired) {
                    return __('Never expired');
                }

                if ($item->expire_date->isPast()) {
                    return Html::tag('span', $item->expire_date->toDateString(), ['class' => 'text-danger'])->toHtml();
                }

                if (now()->diffInDays($item->expire_date) < 3) {
                    return Html::tag('span', $item->expire_date->toDateString(), ['class' => 'text-warning'])->toHtml();
                }

                return $item->expire_date->toDateString();
            })
            ->editColumn('status', function ($item) {
                if ($item->submission_status === 'draft') {
                    return Html::tag('span', __('Draft'), ['class' => 'label-warning status-label dt-badge dt-badge--draft'])->toHtml();
                }

                // Same For Sale / For Rent badge as the properties page (display only).
                $badge = $item->listingBadge();

                return Html::tag('span', $badge['text'], ['class' => 'dt-badge dt-badge--' . $badge['modifier']])->toHtml();
            })
            ->editColumn('moderation_status', function ($item) {
                if ($item->submission_status === 'draft') {
                    return '-';
                }

                return $item->moderation_status->toHtml();
            })
            ->editColumn('seller', function ($item) {
                return $item->member ? $item->member->full_name : null;
            });

        return apply_filters(BASE_FILTER_GET_LIST_DATA, $data, $this->repository->getModel())
            ->addColumn('operations', function ($item) use ($unreadConsultCounts) {
                $edit = 'public.account.properties.wizard.show';
                $delete = 'public.account.properties.destroy';
                $isDraft = $item->submission_status === 'draft';
                $consultCount = $unreadConsultCounts[$item->id] ?? '';

                return view('plugins/real-estate::account.table.actions', compact('edit', 'delete', 'item', 'isDraft', 'consultCount'))->render();
            })
            ->escapeColumns([])
            ->make(true);
    }

    /**
     * {@inheritdoc}
     */
    public function query()
    {
        $model = $this->repository->getModel();
        $select = [
            're_properties.id',
            're_properties.name',
            're_properties.images',
            're_properties.created_at',
            're_properties.status',
            're_properties.moderation_status',
            're_properties.expire_date',
            're_properties.member_id',
            're_properties.submission_status',
            're_properties.never_expired',
            're_properties.type',
        ];

        $query = $model
            ->select($select)
            ->with('member')
            ->where([
                're_properties.author_id'   => auth('account')->user()->getAuthIdentifier(),
                're_properties.author_type' => Account::class,
                're_properties.is_deleted'  => 0
            ]);

        return $this->applyScopes(apply_filters(BASE_FILTER_TABLE_QUERY, $query, $model, $select));
    }

    /**
     * {@inheritdoc}
     */
    public function buttons()
    {
        $buttons = [];
        if (auth('account')->user()->canPost()) {
            $buttons = $this->addCreateButton(route('public.account.properties.wizard.show'), null);
        }

        return apply_filters(BASE_FILTER_TABLE_BUTTONS, $buttons, Account::class);
    }

    /**
     * @return array
     */
    public function columns()
    {
        $columns = parent::columns();
        Arr::forget($columns, 'author_id');

        $columns['expire_date'] = [
            'name'  => 're_properties.expire_date',
            'title' => __('Expire date'),
            'width' => '150px',
        ];

        $columns['seller'] = [
            'name'  => 're_properties.member_id',
            'title' => __('Seller'),
            'width' => '150px',
        ];

        return $columns;
    }

    /**
     * @return array
     */
    public function getDefaultButtons(): array
    {
        return ['reload'];
    }
}
