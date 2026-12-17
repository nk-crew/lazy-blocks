/**
 * Internal dependencies
 */
import IconSetting from '../../../block-builder/block/icon-setting';
import AddButton from '../../../components/add-button';
import BaseControl from '../../../components/base-control';
import BlockSlug from '../../../components/block-slug';
import Box from '../../../components/box';
import CheckboxList from '../../../components/checkbox-list';
import Choices from '../../../components/choices';
import OptionalSetting from '../../../components/control-option';
import {
	ChoicesSetting,
	MultipleSetting,
	OutputFormatSetting,
	ToggleSetting,
} from '../../../components/control-settings';
import Copied from '../../../components/copied';
import DocumentTabs from '../../../components/document-tabs';
import DragHandle from '../../../components/drag-handle';
import IconPicker from '../../../components/icon-picker';
import LinkField, { LinkFieldInContent } from '../../../components/link-field';
import MediaField from '../../../components/media-field';
import Modal from '../../../components/modal';
import RemoveButton from '../../../components/remove-button';
import Select from '../../../components/select';
import SettingRow from '../../../components/setting-row';
import SortableList, { SortableItem } from '../../../components/sortable-list';
import Tabs from '../../../components/tabs';

export function get() {
	return {
		AddButton,
		BaseControl,
		BlockSlug,
		Box,
		CheckboxList,
		Choices,
		ChoicesSetting,
		Copied,
		DocumentTabs,
		DragHandle,
		IconPicker,
		IconSetting,
		LinkField,
		LinkFieldInContent,
		MediaField,
		Modal,
		MultipleSetting,
		OptionalSetting,
		OutputFormatSetting,
		RemoveButton,
		Select,
		SettingRow,
		SortableItem,
		SortableList,
		Tabs,
		ToggleSetting,
	};
}
