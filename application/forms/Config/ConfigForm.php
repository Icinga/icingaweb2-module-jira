<?php

// SPDX-FileCopyrightText: 2022 Icinga GmbH <https://icinga.com>
// SPDX-License-Identifier: GPL-3.0-or-later

namespace Icinga\Module\Jira\Forms\Config;

use Exception;
use Icinga\Application\Config;
use Icinga\Module\Jira\RestApi;
use Icinga\Web\Session;
use ipl\Html\FormElement\FieldsetElement;
use ipl\Validator\CallbackValidator;
use ipl\Web\Common\CsrfCounterMeasure;
use ipl\Web\Compat\CompatForm;

class ConfigForm extends CompatForm
{
    use CsrfCounterMeasure;

    protected function assemble()
    {
        $this->addElement($this->createCsrfCounterMeasure(Session::getSession()->getId()));

        // Fieldset for API
        $api = (new FieldsetElement(
            'api',
            [
                'label' => $this->translate('API Configuration'),
            ]
        ));

        $this->addElement($api);

        $api->addElement(
            'text',
            'host',
            [
                'label'       => $this->translate('Host'),
                'description' => $this->translate('Jira host name or IP address'),
                'required'    => true,
            ]
        )->addElement(
            'text',
            'port',
            [
                'label' => $this->translate('Port'),
            ]
        )->addElement(
            'text',
            'path',
            [
                'label' => $this->translate('Path'),
            ]
        )->addElement(
            'text',
            'scheme',
            [
                'label'       => $this->translate('Scheme'),
                'description' => $this->translate('Protocol used by Jira (http / https)'),
            ]
        )->addElement(
            'text',
            'proxy',
            [
                'label'    => $this->translate('Proxy Server'),
                'description' => $this->translate(
                    'Proxy Server used to connect to Jira if needed, '
                    . 'format <hostname or IP>:<port>'
                ),
                'required' => false,
            ]
        );

        $this->addElement(
            'select',
            'auth_type',
            [
                'class'       => 'autosubmit',
                'label'       => $this->translate('Authentication Type'),
                'description' => $this->translate('Method used to authenticate with the Jira API'),
                'required'    => true,
                'options'     => [
                    'basic'  => $this->translate('Username / Password'),
                    'bearer' => $this->translate('Bearer Token')
                ],
                'value'       => 'basic'
            ]
        );

        if ($this->getValue('auth_type') === 'bearer') {
            $this->addElement(
                'password',
                'token',
                [
                    'label'       => $this->translate('Bearer Token'),
                    'description' => $this->translate(
                        'Personal Access Token or Bearer token used to authenticate with Jira'
                    ),
                    'required'    => true
                ]
            );
        } else {
            $this->addElement(
                'text',
                'username',
                [
                    'label'    => $this->translate('Username'),
                    'required' => true,
                ]
            );

            $this->addElement(
                'password',
                'password',
                [
                    'label'    => $this->translate('Password'),
                    'required' => true,
                ]
            );
        }

        // Fieldset for deployment type
        $deployment = (new FieldsetElement(
            'deployment',
            [
                'label'       => $this->translate('Deployment Settings'),
                'description' => $this->translate('Configure where Jira has been deployed.')
            ]
        ));

        $this->addElement($deployment);

        $apiValues = $this->getValue('api');

        $deployment->addElement(
            'select',
            'type',
            [
                'class'         => 'autosubmit',
                'label'         => $this->translate('Deployment Type'),
                'required'      => true,
                'options'       => [
                    'cloud'  => $this->translate('Cloud'),
                    'server' => $this->translate('Server')
                ],
                'value'         => 'cloud',
                'validators'    => [
                    'Callback' => function ($value, $validator) use ($apiValues) {
                        /** @var CallbackValidator $validator */
                        if ($this->getValue('auth_type') === 'bearer') {
                            $token = $this->getValue('token');
                            if ($token !== null && is_array($apiValues)) {
                                $apiValues['token'] = $token;
                                Config::module('jira')
                                    ->setSection('api', $apiValues);
                            }
                        } else {
                            $password = $this->getValue('password');
                            if ($password !== null) {
                                $apiValues['username'] = $this->getValue('username');
                                $apiValues['password'] = $password;
                                Config::module('jira')
                                    ->setSection('api', $apiValues);
                            }
                        }

                        try {
                            $serverInfo = RestApi::fromConfig()->getServerInfo();
                        } catch (Exception $e) {
                            $validator->addMessage($this->translate($e->getMessage()));

                            return false;
                        }

                        if ($value !== strtolower($serverInfo->deploymentType)) {
                            $validator->addMessage($this->translate('Jira seems to be deployed differently.'));

                            return false;
                        }

                        return true;
                    }
                ]
            ]
        );

        if ($deployment->getValue('type') === 'cloud') {
            $deployment->addElement(
                'checkbox',
                'legacy',
                [
                    'label'          => $this->translate('Legacy compatibility'),
                    'class'          => 'autosubmit',
                    'checkedValue'   => '1',
                    'uncheckedValue' => '0',
                    'value'          => '1'
                ]
            );
        }

        // Fieldset for Jira Key Fields
        $keyFields = (new FieldsetElement(
            'key_fields',
            [
                'label'       => $this->translate('Key Fields'),
                'description' => $this->translate(
                    'The module requires you to create two custom fields in Jira that represent '
                    . '"icingaKey" and "icingaStatus".'
                )
            ]
        ));

        $this->addElement($keyFields);

        $keyFields->addElement(
            'text',
            'icingaKey',
            [
                'label'       => 'icingaKey',
                'description' => $this->translate(
                    'Custom field to figure out whether an issue for the given object already exists'
                ),
                'required'    => true,
                'value'       => $this->getElement('key_fields')->getValue('icingaKey') ?? 'icingaKey'
            ]
        )->addElement(
            'text',
            'icingaStatus',
            [
                'label'       => 'icingaStatus',
                'description' => $this->translate(
                    'Custom field that represents the status of icinga object'
                ),
                'required'    => true,
                'value'       => $this->getElement('key_fields')->getValue('icingaStatus') ?? 'icingaStatus',
                'validators'  => [
                    'Callback' => function ($value, $validator) {
                        /** @var CallbackValidator $validator */

                        if ($value === $this->getElement('key_fields')->getValue('icingaKey')) {
                            $validator->addMessage($this->translate(
                                'icingaStatus and icingaKey cannot be the same field.'
                            ));

                            return false;
                        }

                        return true;
                    }
                ]
            ]
        );

        // Fieldset for UI
        $ui = (new FieldsetElement(
            'ui',
            [
                'label'       => $this->translate('Issue Defaults'),
                'description' => $this->translate(
                    'Default project and issue type to be used for creating Jira tickets.'
                    . ' Please note that the project settings must represent project keys, not display names.'
                )
            ]
        ));

        $this->addElement($ui);

        $ui->addElement(
            'text',
            'default_project',
            [
                'label' => $this->translate('Default Project'),
            ]
        )->addElement(
            'text',
            'default_issuetype',
            [
                'label' => $this->translate('Default Issue Type'),
            ]
        );

        // Fieldset for Icinga web Url
        $iw = (new FieldsetElement(
            'icingaweb',
            [
                'label'       => $this->translate('Icinga Web Link'),
                'description' => $this->translate(
                    'If you want to have links pointing back to your Icinga Installation in your Jira issues, '
                    . 'you need to fill the Url setting.'
                )
            ]
        ));

        $this->addElement($iw);

        $iw->addElement(
            'text',
            'url',
            [
                'label' => $this->translate('URL'),
            ]
        );

        $this->addElement(
            'submit',
            'submit',
            [
                'label' => $this->translate('Save Changes')
            ]
        );
    }

    /**
     * Get the values for all but ignored elements
     *
     * Authentication credentials are treated as elements under api fieldset
     *
     * @return array Values as name-value pairs
     */
    public function getValues()
    {
        $values = parent::getValues();
        if (! isset($values['api']) || ! is_array($values['api'])) {
            $values['api'] = [];
        }

        if (($values['auth_type'] ?? 'basic') === 'bearer') {
            $values['api']['token'] = $values['token'] ?? null;
            $values['api']['username'] = null;
            $values['api']['password'] = null;
        } else {
            $values['api']['username'] = $values['username'] ?? null;
            $values['api']['password'] = $values['password'] ?? null;
            $values['api']['token'] = null;
        }

        unset($values['auth_type'], $values['username'], $values['password'], $values['token']);

        return $values;
    }

    /**
     * Populate values of registered elements of ConfigForm
     *
     * Authentication credentials are separated from api section
     *
     * @param $values
     *
     * @return $this
     */
    public function populate($values)
    {
        if ($values instanceof Config) {
            $values = $values->toArray();
        }

        if (isset($values['api']) && is_array($values['api'])) {
            $api = $values['api'];

            if (isset($api['username'])) {
                $values['username'] = $api['username'];
            }
            if (isset($api['password'])) {
                $values['password'] = $api['password'];
            }
            if (isset($api['token'])) {
                $values['token'] = $api['token'];
            }
            if (! isset($values['auth_type'])) {
                $values['auth_type'] = isset($api['token']) && $api['token'] !== '' ? 'bearer' : 'basic';
            }

            unset($api['username'], $api['password'], $api['token']);

            $values['api'] = $api;
        }

        parent::populate($values);

        return $this;
    }
}
