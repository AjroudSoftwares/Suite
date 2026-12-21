<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin as BaseAdmin;
use App\Entity\Admin;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;

/**
 * Users of the back office. The password is typed twice and hashed by the form (hash_property_path); left empty, the
 * current password is kept.
 */
#[AsAdmin(Admin::class, name: 'user', label: 'admin.resource.user', singular: 'admin.resource.user_one', icon: 'bi:people', group: 'admin.group.settings', order: 50)]
final class UserAdmin extends BaseAdmin
{
    public function fields(Fields $fields): void
    {
        $fields->id();
        $fields->text('username')->filterable();
        $fields->email('email');
        $fields->choice('roles', ['ROLE_ADMIN' => 'admin.user.role_admin', 'ROLE_SALES' => 'admin.user.role_sales', 'ROLE_ACCOUNTANT' => 'admin.user.role_accountant', 'ROLE_PODCAST_USER' => 'admin.user.role_podcast'])
            ->form(null, ['multiple' => true, 'expanded' => true])->help('admin.user.roles_help');
        $fields->text('plainPassword')->onlyOnForm()->help('admin.user.password_help')->form(RepeatedType::class, [
            'type' => PasswordType::class,
            'mapped' => false,
            'required' => false,
            'first_options' => ['label' => 'admin.user.password', 'hash_property_path' => 'password', 'attr' => ['autocomplete' => 'new-password']],
            'second_options' => ['label' => 'admin.user.password_again', 'attr' => ['autocomplete' => 'new-password']],
            'translation_domain' => 'messages',
        ]);
    }
}
