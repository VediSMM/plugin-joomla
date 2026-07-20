# VediSMM for Joomla Guide

VediSMM for Joomla is a system plugin that sends administrator-approved articles to VediSMM.

## Setup

1. Install `pkg_vedismm.zip` in Joomla Extensions.
2. Enable the System - VediSMM plugin.
3. Add a VediSMM API token in the plugin parameters.
4. Leave the token field empty to keep the saved token.

## Workflow

The plugin creates a VediSMM draft first. Scheduling and publishing are explicit authenticated administrator actions protected by Joomla ACL and form tokens.
