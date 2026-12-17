/**
 * Internal dependencies
 */
import IconSetting from '../../../block-builder/block/icon-setting';
import BaseControl from '../../../components/base-control';
import BlockSlug from '../../../components/block-slug';
import Box from '../../../components/box';
import CheckboxList from '../../../components/checkbox-list';
import Choices from '../../../components/choices';
import Copied from '../../../components/copied';
import DocumentTabs from '../../../components/document-tabs';
import DragHandle from '../../../components/drag-handle';
import IconPicker from '../../../components/icon-picker';
import LinkField, { LinkFieldInContent } from '../../../components/link-field';
import Modal from '../../../components/modal';
import Select from '../../../components/select';
import SortableList, { SortableItem } from '../../../components/sortable-list';
import Tabs from '../../../components/tabs';

export function get() {
	return {
		BaseControl,
		BlockSlug,
		Box,
		CheckboxList,
		Choices,
		Copied,
		DocumentTabs,
		DragHandle,
		IconPicker,
		IconSetting,
		LinkField,
		LinkFieldInContent,
		Modal,
		Select,
		SortableItem,
		SortableList,
		Tabs,
	};
}
