import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, ComboboxControl, Notice, Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import metadata from '../../blocks/variable/block.json';

const getItems = () =>
	( typeof forwpSmartVariables !== 'undefined' &&
		Array.isArray( forwpSmartVariables.items ) &&
		forwpSmartVariables.items ) ||
	[];

registerBlockType( metadata.name, {
	edit: ( { attributes, setAttributes } ) => {
		const { slug } = attributes;
		const items = getItems();
		const selected = items.find( ( item ) => item.slug === slug );
		const preview = selected ? selected.value : '';

		const options = items.map( ( item ) => ( {
			label: `${ item.title } (${ item.slug })`,
			value: item.slug,
		} ) );

		const blockProps = useBlockProps( {
			className: 'forwp-variable',
		} );

		return (
			<>
				<InspectorControls>
					<PanelBody
						title={ __( 'Variable', '4wp-smart-link' ) }
						initialOpen
					>
						{ items.length === 0 ? (
							<Notice status="warning" isDismissible={ false }>
								{ __(
									'No variables yet. Create one under 4WP Variables.',
									'4wp-smart-link'
								) }
							</Notice>
						) : (
							<ComboboxControl
								label={ __( 'Variable', '4wp-smart-link' ) }
								help={ __(
									'Type to search by name or unique key.',
									'4wp-smart-link'
								) }
								value={ slug || null }
								options={ options }
								onChange={ ( value ) =>
									setAttributes( {
										slug: value ? String( value ) : '',
									} )
								}
								allowReset
							/>
						) }
						{ typeof forwpSmartVariables !== 'undefined' &&
							forwpSmartVariables.editUrl && (
								<Button
									variant="link"
									href={ forwpSmartVariables.editUrl }
									target="_blank"
									rel="noopener noreferrer"
									style={ { marginTop: '8px' } }
								>
									{ __(
										'Manage variables',
										'4wp-smart-link'
									) }
								</Button>
							) }
					</PanelBody>
				</InspectorControls>
				<span { ...blockProps }>
					{ slug
						? preview ||
						  __( '(empty value)', '4wp-smart-link' )
						: __(
								'Select a variable…',
								'4wp-smart-link'
						  ) }
				</span>
			</>
		);
	},
	save: () => null,
} );
