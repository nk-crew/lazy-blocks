/**
 * Internal dependencies
 */
import IconSetting from '../../../block-builder/block/icon-setting';
import BaseControl from '../../../components/base-control';
import BlockSlug from '../../../components/block-slug';
import Box from '../../../components/box';
import Choices from '../../../components/choices';
import Copied from '../../../components/copied';
import DocumentTabs from '../../../components/document-tabs';
import IconPicker from '../../../components/icon-picker';
import Modal from '../../../components/modal';
import Select from '../../../components/select';
import Tabs from '../../../components/tabs';

export function get() {
	return {
		BaseControl,
		BlockSlug,
		Box,
		Choices,
		Copied,
		DocumentTabs,
		IconPicker,
		IconSetting,
		Modal,
		Select,
		Tabs,
	};
}
