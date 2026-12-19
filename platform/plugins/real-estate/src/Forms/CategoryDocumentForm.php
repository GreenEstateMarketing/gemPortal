<?php

namespace Botble\RealEstate\Forms;

use Botble\Base\Forms\FormAbstract;
use Botble\RealEstate\Http\Requests\CategoryDocumentRequest;
use Botble\RealEstate\Models\Category;
use Botble\RealEstate\Models\CategoryDocument;
use Botble\RealEstate\Repositories\Interfaces\CategoryDocumentInterface;
use Botble\RealEstate\Repositories\Interfaces\CategoryInterface;
use Botble\RealEstate\Repositories\Interfaces\DocumentInterface;
use Assets;

class CategoryDocumentForm extends FormAbstract
{
    protected $categoryDocumentRepo;

    protected $documentRepo;

    protected $categoryRepo;

    public function __construct(
        CategoryDocumentInterface $categoryDocumentRepo,
        DocumentInterface         $documentRepo,
        CategoryInterface         $categoryRepo
    )
    {
        parent::__construct();
        $this->categoryDocumentRepo = $categoryDocumentRepo;
        $this->documentRepo = $documentRepo;
        $this->categoryRepo = $categoryRepo;
    }

    public function buildForm()
    {
        Assets::addScripts(['input-mask']);

        $documents = $this->documentRepo->pluck('documents.name', 'documents.id');
        // Only the fixed property types (SCRUM-116) - not retired categories.
        $categories = CategoryDocument::categoryChoices();

        $this
            ->setupModel(new CategoryDocument())
            ->setValidatorClass(CategoryDocumentRequest::class)
            ->withCustomFields()
            ->add('document_id', 'customSelect', [
                'label' => 'Document',
                'label_attr' => ['class' => 'control-label'],
                'wrapper' => [
                    'class' => 'form-group col-md-6',
                ],
                'attr' => [
                    'class' => 'form-control select-full',
                ],
                'choices' => $documents,
            ])->add('category_id', 'customSelect', [
                'label' => 'Property type',
                'label_attr' => ['class' => 'control-label'],
                'wrapper' => [
                    'class' => 'form-group col-md-6',
                ],
                'attr' => [
                    'class' => 'form-control select-full',
                ],
                'choices' => $categories,
            ])->add('heading', 'text', [
                'label' => 'Heading',
                'label_attr' => ['class' => 'control-label'],
                'wrapper' => [
                    'class' => 'form-group col-md-6',
                ],
                'attr' => [
                    'placeholder' => 'e.g. Ownership',
                    'data-counter' => 120,
                ],
                'help_block' => [
                    'text' => 'Documents with the same heading are grouped together in the wizard.',
                ],
            ])->add('sub_heading', 'text', [
                'label' => 'Sub heading',
                'label_attr' => ['class' => 'control-label'],
                'wrapper' => [
                    'class' => 'form-group col-md-6',
                ],
                'attr' => [
                    'placeholder' => 'e.g. Allotment / Transfer Letter / Registry',
                    'data-counter' => 120,
                ],
                'help_block' => [
                    'text' => 'Shown above the upload field. Leave empty to use the document name.',
                ],
            ])->add('required', 'onOff', [
                'label' => 'Required?',
                'label_attr' => ['class' => 'control-label'],
                'default_value' => true,
            ]);
    }
}