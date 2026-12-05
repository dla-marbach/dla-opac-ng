/**
 * JavaScript for the TYPO3 find extension.
 *
 * Passes underlying query information using POST to enable result paging on detail pages
 * (onclick="return tx_find.detailViewWithPaging(this)" in the templates). Search form, facets and
 * autocomplete are handled by instant-search.js, decisiontree.js and autocomplete.js.
 *
 * 2013-2019 Sven-S. Porst <ssp-web@earthlingsoft.net>
 */
var tx_find = (function () {

  var URLParameterPrefix = 'tx_find_find';


  /**
   * Called by links to detail view pages for which result paging is required.
   *    * passes the detail page information in GET parameters (for good URLs)
   *    * passes the query information in POST parameters
   *    * the server can then render the details page while still having information
   *        about the original query for paging
   *
   * @param {DOMElement} element receiver of the click event
   * @param {int} position number of the result to go to [optional]
   * @returns Boolean false when the POST request was submitted, true otherwise
   */
  var detailViewWithPaging = function (element, position) {

    /**
     * Recursively creates input elements with values for the content of the passed object.
     * e.g. use the object { 'top' : {'a': 'b'}, 'second': 2} to create
     * <input name="prefix[top][a]" value="b"/>
     * <input name="prefix[second]" value="2"/>
     *
     * @param {string} prefix name attribute prefix
     * @param {object} object data to build the <input> elements from
     * @returns array of DOMElements
     */
    var inputsWithPrefixForObject = function (prefix, object) {
      var inputs = [];
      for (var key in object) {
        var prefixWithKey = prefix + '[' + key + ']';
        var value = object[key];
        if (typeof (value) === 'object') {
          inputs = inputs.concat(inputsWithPrefixForObject(prefixWithKey, value));
        } else {
          inputs.push(inputWithNameAndValue(prefixWithKey, value));
        }
      }
      return inputs;
    };


    /**
     * Creates an <input> element for the given name and value.
     *
     * @param {string} name for name property of the <input> element
     * @param {string} value for value property of the <input> element
     * @returns DOMElement <input> element
     */
    var inputWithNameAndValue = function (name, value) {
      var input = document.createElement('input');
      input.name = name;
      input.value = value;
      input.type = 'hidden';
      return input;
    };


    if (underlyingQuery) {
      // Try to determine position if it is not set explicitly (we should be in the main result list).
      var jLI = jQuery(element).parents('li');
      var jOL = jLI.parents('ol');
      if (position) {
        underlyingQuery.position = position;
      } else if (jOL) {
        underlyingQuery.position = parseInt(jOL.attr('start'), 10) + parseInt(jLI.index(), 10);
      }

      var form = document.createElement('form');
      var linkURL = element.getAttribute('href');
      form.action = linkURL;
      form.method = 'POST';
      form.style = 'display:none;';
      document.body.appendChild(form);

      var inputs = inputsWithPrefixForObject(URLParameterPrefix + '[underlyingQuery]', underlyingQuery);
      for (var inputIndex in inputs) {
        form.appendChild(inputs[inputIndex]);
      }
      ;

      result = form.submit();
      return false;
    }

    return true;
  };


  return {
    'detailViewWithPaging': detailViewWithPaging,
    'URLParameterPrefix': URLParameterPrefix
  };

})();
